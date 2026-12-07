<?php

declare(strict_types=1);

namespace App\Services\Accounts;

final class SocialAccountService
{
    public function __construct(private ?AccountRepository $repository = null)
    {
        $this->repository ??= new AccountRepository();
    }

    /** Resolve one verified provider subject into the existing learner-account system. */
    public function authenticate(string $provider, string $subject): ?array
    {
        if (!in_array($provider, SocialAuthConfiguration::PROVIDERS, true)
            || preg_match('/\A[A-Za-z0-9._:-]{1,255}\z/', $subject) !== 1) {
            return null;
        }
        $account = $this->repository->findByProviderIdentity($provider, $subject);
        if (is_array($account)) {
            return ($account['status'] ?? '') === 'active' ? $account : null;
        }

        $address = trim((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        if (filter_var($address, FILTER_VALIDATE_IP) === false) $address = 'unknown';
        if (!$this->repository->reserveAttempts([
            'social-registration-ip:' . hash('sha256', $address) => 5,
        ], 3600)) {
            return null;
        }

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $now = gmdate(DATE_ATOM);
            $recoveryCodes = AccountService::newRecoveryCodes();
            $account = [
                'account_id' => 'account-' . bin2hex(random_bytes(16)),
                'learner_id' => 'account-learner-' . bin2hex(random_bytes(16)),
                'username' => 'social-' . bin2hex(random_bytes(8)),
                'password_hash' => null,
                'created_at' => $now,
                'updated_at' => $now,
                'auth_version' => 1,
                'status' => 'active',
                'deletion_requested_at' => null,
                'preferences' => AccountService::defaultPreferences(),
                'recovery_code_hashes' => array_map(
                    static fn(string $code): string => hash('sha256', AccountService::normalizeRecoveryCode($code)),
                    $recoveryCodes
                ),
                'social_identities' => [[
                    'provider' => $provider,
                    'subject' => $subject,
                    'linked_at' => $now,
                ]],
            ];
            if ($this->repository->create($account)) {
                $account['social_registration_recovery_codes'] = $recoveryCodes;
                return $account;
            }
            $existing = $this->repository->findByProviderIdentity($provider, $subject);
            if (is_array($existing)) {
                return ($existing['status'] ?? '') === 'active' ? $existing : null;
            }
        }
        return null;
    }

    public function link(string $accountId, string $provider, string $subject): string
    {
        return $this->repository->linkProviderIdentity($accountId, $provider, $subject, gmdate(DATE_ATOM));
    }

    public function unlink(string $accountId, string $provider): string
    {
        return $this->repository->unlinkProviderIdentity($accountId, $provider);
    }
}
