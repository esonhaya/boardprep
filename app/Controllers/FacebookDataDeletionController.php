<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Services\Accounts\AccountDeletionService;
use App\Services\Accounts\AccountRepository;
use App\Services\Accounts\SocialAuthConfiguration;
use App\Services\Accounts\FacebookSignedRequestValidator;
use RuntimeException;
use Throwable;

final class FacebookDataDeletionController
{
    public static function deauthorize(): void
    {
        self::handle();
    }

    public static function requestDeletion(): void
    {
        self::handle();
    }

    private static function handle(): void
    {
        header('Cache-Control: no-store, max-age=0');
        header('Pragma: no-cache');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        $secret = SocialAuthConfiguration::facebookAppSecret();
        $appId = SocialAuthConfiguration::facebookAppId();
        $origin = SocialAuthConfiguration::origin();
        if ($secret === null || $appId === null || $origin === null) {
            self::respond(503, ['error' => 'Data deletion callback is not configured.']);
        }
        try {
            $signed = Request::input('signed_request');
            if (!is_string($signed)) {
                throw new RuntimeException('The signed provider request is invalid.');
            }
            $request = FacebookSignedRequestValidator::validate($signed, $secret);
            $repository = new AccountRepository();
            $account = $repository->findByProviderIdentity('facebook', $request['user_id']);
            if (is_array($account)) {
                $hasPassword = is_string($account['password_hash'] ?? null) && $account['password_hash'] !== '';
                $otherIdentities = array_values(array_filter(
                    (array) ($account['social_identities'] ?? []),
                    static fn(mixed $identity): bool => is_array($identity) && ($identity['provider'] ?? null) !== 'facebook'
                ));
                if ($hasPassword || $otherIdentities !== []) {
                    $result = $repository->unlinkProviderIdentity((string) $account['account_id'], 'facebook');
                    if (!in_array($result, ['unlinked', 'not_linked'], true)) {
                        throw new RuntimeException('The provider identity could not be removed safely.');
                    }
                } else {
                    $updated = $repository->updateById((string) $account['account_id'], static function (array $current): array {
                        if (($current['status'] ?? '') === 'active') {
                            $current['status'] = 'deletion_requested';
                            $current['deletion_requested_at'] = gmdate(DATE_ATOM);
                            $current['auth_version'] = (int) ($current['auth_version'] ?? 1) + 1;
                            $current['updated_at'] = gmdate(DATE_ATOM);
                        }
                        return $current;
                    });
                    if (!is_array($updated)) {
                        throw new RuntimeException('The account could not be scheduled for deletion.');
                    }
                    (new AccountDeletionService())->process((string) $account['account_id']);
                }
            }

            self::respond(200, [
                'url' => $origin . '/privacy',
                'confirmation_code' => bin2hex(random_bytes(16)),
            ]);
        } catch (Throwable) {
            self::respond(503, ['error' => 'The data request could not be completed.']);
        }
    }

    private static function respond(int $status, array $payload): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        exit;
    }
}
