<?php

declare(strict_types=1);

namespace App\Services\Accounts;

use GuzzleHttp\Client;
use League\OAuth2\Client\Provider\GenericProvider;
use RuntimeException;
use Throwable;

final class SocialOAuthClient implements SocialOAuthClientInterface
{
    public function __construct(
        private ?GoogleIdTokenValidator $googleTokens = null,
        private ?Client $httpClient = null
    )
    {
        $this->googleTokens ??= new GoogleIdTokenValidator();
    }

    public function authorizationRequest(string $provider, string $state, string $nonce): array
    {
        $client = $this->provider($provider);
        $options = [
            'state' => $state,
            'scope' => $provider === 'google' ? ['openid', 'email'] : ['public_profile'],
        ];
        if ($provider === 'google') {
            $options['nonce'] = $nonce;
        }
        $url = $client->getAuthorizationUrl($options);
        $verifier = $provider === 'google' ? $client->getPkceCode() : '';
        if ($provider === 'google' && (!is_string($verifier) || $verifier === '')) {
            throw new RuntimeException('The provider authorization request could not be protected.');
        }
        return ['url' => $url, 'code_verifier' => is_string($verifier) ? $verifier : ''];
    }

    public function resolveIdentity(string $provider, string $code, string $codeVerifier, string $nonce): array
    {
        if (strlen($code) > 4096 || $code === '' || strlen($codeVerifier) > 128
            || ($provider === 'google' && $codeVerifier === '')) {
            throw new RuntimeException('The provider response is invalid.');
        }
        $client = $this->provider($provider);
        if ($provider === 'google') $client->setPkceCode($codeVerifier);
        try {
            $token = $client->getAccessToken('authorization_code', ['code' => $code]);
            if ($provider === 'google') {
                $values = $token->getValues();
                $idToken = is_string($values['id_token'] ?? null) ? $values['id_token'] : '';
                $settings = SocialAuthConfiguration::provider('google');
                if ($settings === null) {
                    throw new RuntimeException('Google sign-in is unavailable.');
                }
                return $this->googleTokens->validate($idToken, $settings['client_id'], $nonce);
            }
            return $this->facebookIdentity($client, $token);
        } catch (Throwable $exception) {
            throw new RuntimeException('The provider could not verify this sign-in. Please try again.', 0, $exception);
        }
    }

    private function provider(string $name): GenericProvider
    {
        $settings = SocialAuthConfiguration::provider($name);
        if ($settings === null) {
            throw new RuntimeException('Social sign-in is unavailable.');
        }

        $common = [
            'clientId' => $settings['client_id'],
            'clientSecret' => $settings['client_secret'],
            'redirectUri' => $settings['callback'],
            'http_errors' => false,
        ];
        $httpClient = $this->httpClient ?? new Client([
            'timeout' => 10,
            'connect_timeout' => 4,
            'allow_redirects' => false,
            'verify' => true,
            'http_errors' => false,
        ]);

        if ($name === 'google') {
            return new GoogleOAuthProvider($common + [
                'pkceMethod' => GenericProvider::PKCE_METHOD_S256,
                'urlAuthorize' => 'https://accounts.google.com/o/oauth2/v2/auth',
                'urlAccessToken' => 'https://oauth2.googleapis.com/token',
                'urlResourceOwnerDetails' => 'https://openidconnect.googleapis.com/v1/userinfo',
                'scopes' => ['openid', 'email'],
                'scopeSeparator' => ' ',
            ], ['httpClient' => $httpClient]);
        }
        if ($name === 'facebook') {
            return new GenericProvider($common + [
                'urlAuthorize' => 'https://www.facebook.com/' . SocialAuthConfiguration::FACEBOOK_GRAPH_VERSION . '/dialog/oauth',
                'urlAccessToken' => 'https://graph.facebook.com/' . SocialAuthConfiguration::FACEBOOK_GRAPH_VERSION . '/oauth/access_token',
                'urlResourceOwnerDetails' => 'https://graph.facebook.com/' . SocialAuthConfiguration::FACEBOOK_GRAPH_VERSION . '/me?fields=id',
                'scopes' => ['public_profile'],
                'scopeSeparator' => ',',
            ], ['httpClient' => $httpClient]);
        }

        throw new RuntimeException('Social sign-in is unavailable.');
    }

    /** @return array{subject:string,email_verified:null} */
    private function facebookIdentity(GenericProvider $client, $userToken): array
    {
        $settings = SocialAuthConfiguration::provider('facebook');
        if ($settings === null) {
            throw new RuntimeException('Facebook Login is unavailable.');
        }
        $appToken = $settings['client_id'] . '|' . $settings['client_secret'];
        $accessToken = $userToken->getToken();
        if (!is_string($accessToken) || $accessToken === '' || strlen($accessToken) > 8192) {
            throw new RuntimeException('Facebook returned an invalid access token.');
        }

        $base = 'https://graph.facebook.com/' . SocialAuthConfiguration::FACEBOOK_GRAPH_VERSION;
        $debugRequest = $client->getAuthenticatedRequest(
            'GET',
            $base . '/debug_token?' . http_build_query(['input_token' => $accessToken], '', '&', PHP_QUERY_RFC3986),
            $appToken
        );
        $debug = $client->getParsedResponse($debugRequest);
        $debugData = is_array($debug) && is_array($debug['data'] ?? null) ? $debug['data'] : [];
        FacebookTokenClaims::assertValid($debugData, $settings['client_id'], time());
        $profileRequest = $client->getAuthenticatedRequest('GET', $base . '/me?fields=id', $accessToken);
        $profile = $client->getParsedResponse($profileRequest);
        if (!is_array($profile) || !is_string($profile['id'] ?? null)) {
            throw new RuntimeException('Facebook returned a mismatched account identity.');
        }
        FacebookTokenClaims::assertProfileMatches($debugData, $profile['id']);

        return ['subject' => $profile['id'], 'email_verified' => null];
    }
}

/** Google is OpenID Connect; remove the legacy OAuth approval_prompt parameter. */
final class GoogleOAuthProvider extends GenericProvider
{
    protected function getAuthorizationParameters(array $options)
    {
        $parameters = parent::getAuthorizationParameters($options);
        unset($parameters['approval_prompt']);
        return $parameters;
    }
}
