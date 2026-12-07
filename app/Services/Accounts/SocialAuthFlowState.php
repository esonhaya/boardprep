<?php

declare(strict_types=1);

namespace App\Services\Accounts;

final class SocialAuthFlowState
{
    private const SESSION_KEY = 'boardprep_social_auth_pending';
    private const MAX_PENDING = 4;
    private const LIFETIME_SECONDS = 600;

    /** @param array<string,mixed> $flow */
    public static function store(string $state, array $flow): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE
            || preg_match('/\A[a-f0-9]{64}\z/', $state) !== 1
            || !in_array($flow['provider'] ?? null, SocialAuthConfiguration::PROVIDERS, true)
            || !in_array($flow['intent'] ?? null, ['authenticate', 'link', 'enroll_password', 'delete_account', 'export_account', 'unlink', 'rotate_recovery_codes'], true)
            || !is_string($flow['code_verifier'] ?? null)
            || !is_string($flow['nonce'] ?? null)) {
            return false;
        }
        $pending = is_array($_SESSION[self::SESSION_KEY] ?? null) ? $_SESSION[self::SESSION_KEY] : [];
        foreach ($pending as $key => $entry) {
            if (!is_array($entry) || !is_int($entry['expires_at'] ?? null) || $entry['expires_at'] <= time()) {
                unset($pending[$key]);
            }
        }
        if (count($pending) >= self::MAX_PENDING) {
            uasort($pending, static fn(array $left, array $right): int => ($left['expires_at'] ?? 0) <=> ($right['expires_at'] ?? 0));
            array_shift($pending);
        }
        $flow['expires_at'] = time() + self::LIFETIME_SECONDS;
        $pending[$state] = $flow;
        $_SESSION[self::SESSION_KEY] = $pending;
        return true;
    }

    /** Consume before code exchange so callbacks are one-use, including provider errors. */
    public static function consume(string $state, string $provider): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE
            || preg_match('/\A[a-f0-9]{64}\z/', $state) !== 1) {
            return null;
        }
        $pending = is_array($_SESSION[self::SESSION_KEY] ?? null) ? $_SESSION[self::SESSION_KEY] : [];
        $flow = $pending[$state] ?? null;
        unset($pending[$state]);
        if ($pending === []) unset($_SESSION[self::SESSION_KEY]);
        else $_SESSION[self::SESSION_KEY] = $pending;
        if (!is_array($flow)
            || ($flow['provider'] ?? null) !== $provider
            || !is_int($flow['expires_at'] ?? null)
            || $flow['expires_at'] <= time()) {
            return null;
        }
        return $flow;
    }
}
