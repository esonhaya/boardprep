<?php

declare(strict_types=1);

namespace App\Services\Accounts;

use RuntimeException;

/** Validates Meta's HMAC-SHA256 signed_request format with the configured app secret. */
final class FacebookSignedRequestValidator
{
    /** @return array{user_id:string,issued_at:int} */
    public static function validate(string $signedRequest, string $appSecret, ?int $now = null): array
    {
        if ($appSecret === '' || strlen($signedRequest) > 8192 || substr_count($signedRequest, '.') !== 1) {
            throw new RuntimeException('The signed provider request is invalid.');
        }
        [$encodedSignature, $encodedPayload] = explode('.', $signedRequest, 2);
        $signature = self::decode($encodedSignature);
        $payloadBytes = self::decode($encodedPayload);
        $expected = hash_hmac('sha256', $encodedPayload, $appSecret, true);
        if (!hash_equals($expected, $signature)) {
            throw new RuntimeException('The signed provider request is invalid.');
        }
        $payload = json_decode($payloadBytes, true, 16);
        $now ??= time();
        if (!is_array($payload)
            || ($payload['algorithm'] ?? null) !== 'HMAC-SHA256'
            || !is_string($payload['user_id'] ?? null)
            || preg_match('/\A[0-9]{1,255}\z/', $payload['user_id']) !== 1
            || !is_int($payload['issued_at'] ?? null)
            || $payload['issued_at'] > $now + 60
            || $payload['issued_at'] < $now - 86400) {
            throw new RuntimeException('The signed provider request is invalid.');
        }
        return ['user_id' => $payload['user_id'], 'issued_at' => $payload['issued_at']];
    }

    private static function decode(string $value): string
    {
        if ($value === '' || preg_match('/\A[A-Za-z0-9_-]+\z/', $value) !== 1) {
            throw new RuntimeException('The signed provider request is invalid.');
        }
        $decoded = base64_decode(strtr($value, '-_', '+/') . str_repeat('=', (4 - strlen($value) % 4) % 4), true);
        if (!is_string($decoded)) {
            throw new RuntimeException('The signed provider request is invalid.');
        }
        return $decoded;
    }
}
