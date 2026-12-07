<?php

declare(strict_types=1);

namespace App\Services\Accounts;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use RuntimeException;
use Throwable;

final class GoogleIdTokenValidator
{
    private const JWKS_URL = 'https://www.googleapis.com/oauth2/v3/certs';

    /** @param null|callable():array<string,mixed> $keySetForTest */
    public function __construct(private $keySetForTest = null)
    {
    }

    /** @return array{subject:string,email_verified:bool} */
    public function validate(string $idToken, string $clientId, string $expectedNonce, ?int $now = null): array
    {
        if (strlen($idToken) > 16384 || $idToken === '' || $clientId === '' || $expectedNonce === '') {
            throw new RuntimeException('Google identity response is invalid.');
        }

        try {
            $segments = explode('.', $idToken);
            if (count($segments) !== 3) {
                throw new RuntimeException('Google identity response is malformed.');
            }
            $headerBytes = base64_decode(strtr($segments[0], '-_', '+/') . str_repeat('=', (4 - strlen($segments[0]) % 4) % 4), true);
            $header = is_string($headerBytes) ? json_decode($headerBytes, true, 8) : null;
            if (!is_array($header) || ($header['alg'] ?? null) !== 'RS256' || !is_string($header['kid'] ?? null)) {
                throw new RuntimeException('Google identity response used an unsupported signing algorithm.');
            }
            $keySet = is_callable($this->keySetForTest) ? ($this->keySetForTest)() : $this->fetchKeySet();
            if (!is_array($keySet) || !is_array($keySet['keys'] ?? null) || $keySet['keys'] === []) {
                throw new RuntimeException('Google signing keys are unavailable.');
            }
            $claims = JWT::decode($idToken, JWK::parseKeySet($keySet));
        } catch (Throwable $exception) {
            throw new RuntimeException('Google identity response could not be verified.', 0, $exception);
        }

        $now ??= time();
        $subject = $claims->sub ?? null;
        $issuer = $claims->iss ?? null;
        $audience = $claims->aud ?? null;
        $audienceMatches = is_string($audience)
            ? hash_equals($clientId, $audience)
            : (is_array($audience) && in_array($clientId, $audience, true));
        $authorizedParty = $claims->azp ?? null;

        if (!is_string($subject) || $subject === '' || strlen($subject) > 255
            || !in_array($issuer, ['https://accounts.google.com', 'accounts.google.com'], true)
            || !$audienceMatches
            || (is_array($audience) && count($audience) > 1 && $authorizedParty !== $clientId)
            || ($authorizedParty !== null && $authorizedParty !== $clientId)
            || !is_int($claims->exp ?? null) || $claims->exp <= $now
            || !is_int($claims->iat ?? null) || $claims->iat > $now + 60
            || $claims->iat < $now - 7200
            || !is_string($claims->nonce ?? null) || !hash_equals($expectedNonce, $claims->nonce)
            || !is_string($claims->email ?? null) || filter_var($claims->email, FILTER_VALIDATE_EMAIL) === false
            || ($claims->email_verified ?? null) !== true) {
            throw new RuntimeException('Google identity claims did not meet the sign-in requirements.');
        }

        return ['subject' => $subject, 'email_verified' => true];
    }

    /** @return array<string,mixed> */
    private function fetchKeySet(): array
    {
        try {
            $response = (new Client([
                'timeout' => 8,
                'connect_timeout' => 4,
                'allow_redirects' => false,
                'verify' => true,
            ]))->get(self::JWKS_URL, ['headers' => ['Accept' => 'application/json']]);
            if ($response->getStatusCode() !== 200 || $response->getBody()->getSize() > 131072) {
                throw new RuntimeException('Google signing keys are unavailable.');
            }
            $keySet = json_decode((string) $response->getBody(), true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($keySet)) {
                throw new RuntimeException('Google signing keys are invalid.');
            }
            return $keySet;
        } catch (Throwable $exception) {
            throw new RuntimeException('Google signing keys could not be retrieved.', 0, $exception);
        }
    }
}
