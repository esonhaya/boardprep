<?php

declare(strict_types=1);

namespace App\Services\Accounts;

use App\Core\App;
use Firebase\JWT\JWT;
use League\OAuth2\Client\Provider\GenericProvider;

final class SocialAuthConfiguration
{
    public const PROVIDERS = ['google', 'facebook'];
    public const FACEBOOK_GRAPH_VERSION = 'v27.0';

    /** @return array<string,array{client_id:string,client_secret:string,callback:string}> */
    public static function enabledProviders(): array
    {
        if (!AccountFeatureGate::enabled()
            || !class_exists(GenericProvider::class)
            || !class_exists(JWT::class)) {
            return [];
        }

        $origin = self::validOrigin();
        if ($origin === null) {
            return [];
        }

        $config = (array) App::config('social_auth', []);
        $enabled = [];
        foreach (self::PROVIDERS as $provider) {
            $settings = is_array($config[$provider] ?? null) ? $config[$provider] : [];
            if (($settings['enabled'] ?? false) !== true) {
                continue;
            }
            $clientId = trim((string) ($provider === 'google'
                ? ($settings['client_id'] ?? '')
                : ($settings['app_id'] ?? '')));
            $clientSecret = trim((string) ($settings['client_secret'] ?? $settings['app_secret'] ?? ''));
            if ($clientId === '' || $clientSecret === '' || preg_match('/[\r\n\0]/', $clientId . $clientSecret) === 1) {
                continue;
            }
            $enabled[$provider] = [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'callback' => $origin . '/account/social/' . $provider . '/callback',
            ];
        }

        return $enabled;
    }

    /** @return array{client_id:string,client_secret:string,callback:string}|null */
    public static function provider(string $provider): ?array
    {
        return self::enabledProviders()[$provider] ?? null;
    }

    public static function origin(): ?string
    {
        return self::validOrigin();
    }

    /** The Meta deauthorization and data deletion routes remain configured while login is disabled. */
    public static function facebookAppSecret(): ?string
    {
        $config = (array) App::config('social_auth', []);
        $settings = is_array($config['facebook'] ?? null) ? $config['facebook'] : [];
        $secret = trim((string) ($settings['app_secret'] ?? ''));
        return $secret !== '' && preg_match('/[\r\n\0]/', $secret) !== 1 ? $secret : null;
    }

    public static function facebookAppId(): ?string
    {
        $config = (array) App::config('social_auth', []);
        $settings = is_array($config['facebook'] ?? null) ? $config['facebook'] : [];
        $id = trim((string) ($settings['app_id'] ?? ''));
        return $id !== '' && preg_match('/\A[0-9]+\z/', $id) === 1 ? $id : null;
    }

    private static function validOrigin(): ?string
    {
        $config = (array) App::config('social_auth', []);
        $origin = trim((string) ($config['origin'] ?? ''));
        $parts = parse_url($origin);
        if (!is_array($parts)
            || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            || !is_string($parts['host'] ?? null)
            || $parts['host'] === ''
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || !in_array($parts['path'] ?? '', ['', '/'], true)) {
            return null;
        }

        $scheme = strtolower((string) $parts['scheme']);
        $host = strtolower((string) $parts['host']);
        $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        if ($scheme !== 'https') {
            $environment = (string) App::config('environment', 'production');
            $isLoopback = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
            if ($environment === 'production' || !$isLoopback) {
                return null;
            }
        }

        return $scheme . '://' . $host . $port;
    }
}
