<?php

declare(strict_types=1);

namespace App\Services\Accounts;

use RuntimeException;

final class FacebookTokenClaims
{
    /** @param array<string,mixed> $claims */
    public static function assertIdentityMatches(array $claims, string $expectedAppId, string $profileUserId, int $now): void
    {
        self::assertValid($claims, $expectedAppId, $now);
        self::assertProfileMatches($claims, $profileUserId);
    }

    /** @param array<string,mixed> $claims */
    public static function assertProfileMatches(array $claims, string $profileUserId): void
    {
        if (!is_string($claims['user_id'] ?? null) || !hash_equals($claims['user_id'], $profileUserId)) {
            throw new RuntimeException('Facebook token user and profile identity did not match.');
        }
    }

    /** @param array<string,mixed> $claims */
    public static function assertValid(array $claims, string $expectedAppId, int $now): void
    {
        $subject = $claims['user_id'] ?? null;
        $scopes = $claims['scopes'] ?? null;
        if (($claims['app_id'] ?? null) !== $expectedAppId
            || ($claims['is_valid'] ?? null) !== true
            || ($claims['type'] ?? null) !== 'USER'
            || !is_int($claims['expires_at'] ?? null)
            || $claims['expires_at'] <= $now
            || (isset($claims['data_access_expires_at'])
                && (!is_int($claims['data_access_expires_at'])
                    || ($claims['data_access_expires_at'] > 0 && $claims['data_access_expires_at'] <= $now)))
            || !is_string($subject) || $subject === '' || strlen($subject) > 255
            || !is_array($scopes) || !in_array('public_profile', $scopes, true)) {
            throw new RuntimeException('Facebook access token claims did not meet the sign-in requirements.');
        }
    }
}
