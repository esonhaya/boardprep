<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\Accounts\AccountFeatureGate;
use App\Services\Accounts\AccountRepository;
use App\Services\Accounts\AccountService;
use App\Services\Accounts\AccountSessionService;
use App\Services\Accounts\SocialAccountService;
use App\Services\Accounts\SocialAuthConfiguration;
use App\Services\Accounts\SocialAuthFlowState;
use App\Services\Accounts\SocialOAuthClient;
use App\Services\Shared\CsrfTokenService;
use RuntimeException;
use Throwable;

final class SocialAuthController
{
    public static function startGoogle(): void { self::start('google', 'authenticate', false); }
    public static function startFacebook(): void { self::start('facebook', 'authenticate', false); }
    public static function linkGoogle(): void { self::start('google', 'link', true); }
    public static function linkFacebook(): void { self::start('facebook', 'link', true); }
    public static function enrollPasswordGoogle(): void { self::start('google', 'enroll_password', true); }
    public static function enrollPasswordFacebook(): void { self::start('facebook', 'enroll_password', true); }
    public static function confirmDeleteGoogle(): void { self::start('google', 'delete_account', true); }
    public static function confirmDeleteFacebook(): void { self::start('facebook', 'delete_account', true); }
    public static function confirmExportGoogle(): void { self::start('google', 'export_account', true); }
    public static function confirmExportFacebook(): void { self::start('facebook', 'export_account', true); }
    public static function confirmUnlinkGoogle(): void { self::start('google', 'unlink', true); }
    public static function confirmUnlinkFacebook(): void { self::start('facebook', 'unlink', true); }
    public static function confirmRecoveryCodesGoogle(): void { self::start('google', 'rotate_recovery_codes', true); }
    public static function confirmRecoveryCodesFacebook(): void { self::start('facebook', 'rotate_recovery_codes', true); }

    public static function callbackGoogle(): void { self::callback('google'); }
    public static function callbackFacebook(): void { self::callback('facebook'); }

    public static function unlink(): void
    {
        $account = self::requireAccount();
        if (!CsrfTokenService::valid(Request::input('csrf_token'))) {
            self::finish('/account/security', 'error', 'This sign-in-method form expired. Reload the page and try again.');
        }
        $provider = is_scalar(Request::input('provider')) ? (string) Request::input('provider') : '';
        if (!in_array($provider, SocialAuthConfiguration::PROVIDERS, true)
            || Request::input('confirm_provider') !== $provider) {
            self::finish('/account/security', 'error', 'Confirm the provider name before disconnecting it.');
        }
        $hasPassword = !empty($account['has_password']);
        $passwordConfirmed = $hasPassword
            && (new AccountService())->verifyCurrentPassword(self::text(Request::input('current_password')));
        $providerConfirmed = !$hasPassword && self::consumeSensitiveProof($account, 'unlink_' . $provider);
        if (($hasPassword && !$passwordConfirmed) || (!$hasPassword && !$providerConfirmed)) {
            self::finish('/account/security', 'error', 'The provider was not disconnected. Confirm your password or provider identity and try again.');
        }
        $result = (new SocialAccountService())->unlink((string) $account['account_id'], $provider);
        if ($result === 'unlinked') {
            $updated = (new AccountRepository())->findById((string) $account['account_id']);
            if (is_array($updated)) AccountSessionService::refresh($updated);
            self::finish('/account/security', 'success', 'The sign-in method was disconnected.');
        }
        $message = $result === 'last_auth_method'
            ? 'Add a password or another sign-in method before disconnecting this one.'
            : 'The sign-in method could not be disconnected. Refresh the page and try again.';
        self::finish('/account/security', 'error', $message);
    }

    public static function enrollPassword(): void
    {
        self::requireAccount();
        if (!CsrfTokenService::valid(Request::input('csrf_token'))) {
            self::finish('/account/security', 'error', 'This password form expired. Reconfirm with a provider and try again.');
        }
        $password = self::text(Request::input('new_password'));
        if ($password !== self::text(Request::input('new_password_confirmation'))) {
            self::finish('/account/security', 'error', 'The password entries do not match.');
        }
        try {
            $changed = (new AccountService())->enrollPasswordAfterSocialReauthentication($password);
        } catch (\InvalidArgumentException $exception) {
            self::finish('/account/security', 'error', $exception->getMessage());
        }
        if (!$changed) {
            self::finish('/account/security', 'error', 'Password setup expired or could not be completed. Confirm again with a linked provider.');
        }
        self::finish('/account/security', 'success', 'A password was added. You can now recover access without a provider account.');
    }

    private static function start(string $provider, string $intent, bool $csrfRequired): void
    {
        self::guard($provider);
        $account = AccountSessionService::current();
        if ($intent === 'authenticate' && is_array($account)) {
            Response::redirect('/account/profile', 303);
        }
        if ($intent !== 'authenticate') {
            if (!is_array($account)) Response::redirect('/account/login', 303);
            if ($csrfRequired && !CsrfTokenService::valid(Request::input('csrf_token'))) {
                self::finish('/account/security', 'error', 'This sign-in-method form expired. Reload the page and try again.');
            }
            if ($intent === 'enroll_password' && !empty($account['has_password'])) {
                self::finish('/account/security', 'error', 'This account already has a password. Use the existing password change form.');
            }
        }

        $state = bin2hex(random_bytes(32));
        $nonce = bin2hex(random_bytes(32));
        try {
            $request = (new SocialOAuthClient())->authorizationRequest($provider, $state, $nonce);
        } catch (Throwable) {
            self::finish(self::returnPath($intent), 'error', self::unavailableMessage($provider));
        }
        $flow = [
            'provider' => $provider,
            'intent' => $intent,
            'nonce' => $nonce,
            'code_verifier' => $request['code_verifier'],
        ];
        if (is_array($account)) $flow['account_id'] = $account['account_id'];
        if (!SocialAuthFlowState::store($state, $flow)) {
            self::finish(self::returnPath($intent), 'error', self::unavailableMessage($provider));
        }
        $url = (string) $request['url'];
        $host = parse_url($url, PHP_URL_HOST);
        $allowedHost = $provider === 'google' ? 'accounts.google.com' : 'www.facebook.com';
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || $host !== $allowedHost) {
            self::finish(self::returnPath($intent), 'error', self::unavailableMessage($provider));
        }
        self::noStoreHeaders();
        Response::redirect($url, 302);
    }

    private static function callback(string $provider): void
    {
        self::noStoreHeaders();
        self::guard($provider);
        $state = self::text(Request::query('state'));
        $flow = SocialAuthFlowState::consume($state, $provider);
        if (!is_array($flow)) {
            self::finish('/account/login', 'error', 'This sign-in request expired or was already used. Start again.');
        }
        $intent = (string) ($flow['intent'] ?? 'authenticate');
        $error = self::text(Request::query('error'));
        if ($error !== '') {
            $message = $error === 'access_denied'
                ? 'Sign-in was cancelled. You can retry or choose another method.'
                : self::unavailableMessage($provider);
            self::finish(self::returnPath($intent), 'error', $message);
        }
        $code = self::text(Request::query('code'));
        if ($code === '') self::finish(self::returnPath($intent), 'error', self::unavailableMessage($provider));

        try {
            $identity = (new SocialOAuthClient())->resolveIdentity(
                $provider,
                $code,
                (string) $flow['code_verifier'],
                (string) $flow['nonce']
            );
            $subject = (string) ($identity['subject'] ?? '');
            if ($intent === 'authenticate') {
                if (AccountSessionService::isAuthenticated()) {
                    self::finish('/account/profile', 'error', 'Sign out before signing in with a different account.');
                }
                $account = (new SocialAccountService())->authenticate($provider, $subject);
                if (!is_array($account)) self::finish('/account/login', 'error', self::unavailableMessage($provider));
                $recoveryCodes = is_array($account['social_registration_recovery_codes'] ?? null)
                    ? $account['social_registration_recovery_codes']
                    : null;
                unset($account['social_registration_recovery_codes']);
                AccountSessionService::login($account);
                $_SESSION['social_sensitive_reauth'] = [
                    'account_id' => (string) $account['account_id'],
                    'purpose' => 'social_account_actions',
                    'verified_at' => time(),
                ];
                \SessionService::flash('success', 'You are signed in. Your learning data remains in this account.');
                if ($recoveryCodes !== null) {
                    header('Cache-Control: private, no-store, max-age=0');
                    header('Pragma: no-cache');
                    header('Referrer-Policy: no-referrer');
                    View::render('account/recovery-codes', [
                        'pageTitle' => 'Save account recovery codes | BoardPrep',
                        'codes' => $recoveryCodes,
                        'message' => 'This is a new account. Save these recovery codes now. They are shown once and can set a password if your provider account is unavailable.',
                        'nextUrl' => '/account/profile',
                    ]);
                    return;
                }
                Response::redirect('/account/profile', 303);
            }

            $account = AccountSessionService::current();
            if (!is_array($account) || ($flow['account_id'] ?? null) !== $account['account_id']) {
                self::finish('/account/login', 'error', 'Your account session changed. Sign in again, then retry the action.');
            }
            $record = (new AccountRepository())->findById((string) $account['account_id']);
            if (!is_array($record) || ($record['status'] ?? '') !== 'active') {
                self::finish('/account/login', 'error', 'Your account could not be confirmed. Sign in again.');
            }
            if ($intent === 'link') {
                $result = (new SocialAccountService())->link((string) $account['account_id'], $provider, $subject);
                if ($result !== 'linked' && $result !== 'already_linked') {
                    self::finish('/account/security', 'error', 'This provider identity could not be linked. It may already belong to another account.');
                }
                $updated = (new AccountRepository())->findById((string) $account['account_id']);
                if (is_array($updated)) AccountSessionService::refresh($updated);
                self::finish('/account/security', 'success', 'The provider is connected to this account.');
            }
            if (!self::identityBelongsTo($record, $provider, $subject)) {
                self::finish('/account/security', 'error', 'Reconfirm with a sign-in method already connected to this account.');
            }
            $purpose = match ($intent) {
                'enroll_password' => 'enroll_password',
                'export_account' => 'export_account',
                'unlink' => 'unlink_' . $provider,
                'rotate_recovery_codes' => 'rotate_recovery_codes',
                'delete_account' => 'delete_account',
                default => throw new RuntimeException('The account action is invalid.'),
            };
            $_SESSION['social_sensitive_reauth'] = [
                'account_id' => (string) $account['account_id'],
                'purpose' => $purpose,
                'verified_at' => time(),
            ];
            AccountSessionService::refresh($record);
            $message = match ($intent) {
                'enroll_password' => 'Provider confirmation complete. Set a password within five minutes.',
                'export_account' => 'Provider confirmation complete. Submit the account export within five minutes.',
                'unlink' => 'Provider confirmation complete. Confirm the disconnect within five minutes.',
                'rotate_recovery_codes' => 'Provider confirmation complete. Replace recovery codes within five minutes.',
                default => 'Provider confirmation complete. Submit the deletion form within five minutes.',
            };
            self::finish(in_array($intent, ['enroll_password', 'unlink', 'rotate_recovery_codes'], true) ? '/account/security' : '/account/profile', 'success', $message);
        } catch (Throwable) {
            self::finish(self::returnPath($intent), 'error', self::unavailableMessage($provider));
        }
    }

    private static function guard(string $provider): void
    {
        if (!AccountFeatureGate::enabled() || SocialAuthConfiguration::provider($provider) === null) {
            throw new RuntimeException('Route not found.', 404);
        }
    }

    private static function requireAccount(): array
    {
        if (!AccountFeatureGate::enabled()) throw new RuntimeException('Route not found.', 404);
        $account = AccountSessionService::current();
        if (!is_array($account)) Response::redirect('/account/login', 303);
        return $account;
    }

    private static function identityBelongsTo(array $account, string $provider, string $subject): bool
    {
        foreach ((array) ($account['social_identities'] ?? []) as $identity) {
            if (is_array($identity)
                && ($identity['provider'] ?? null) === $provider
                && ($identity['subject'] ?? null) === $subject) return true;
        }
        return false;
    }

    private static function returnPath(string $intent): string
    {
        return match ($intent) {
            'link', 'enroll_password', 'rotate_recovery_codes' => '/account/security',
            'unlink' => '/account/security',
            'delete_account', 'export_account' => '/account/profile',
            default => '/account/login',
        };
    }

    private static function unavailableMessage(string $provider): string
    {
        $name = $provider === 'google' ? 'Google' : 'Facebook';
        return $name . ' sign-in could not be completed. Try again or use another sign-in method.';
    }

    private static function finish(string $path, string $type, string $message): never
    {
        \SessionService::flash($type, $message);
        Response::redirect($path, 303);
    }

    private static function noStoreHeaders(): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        header('Referrer-Policy: no-referrer');
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private static function consumeSensitiveProof(array $account, string $purpose): bool
    {
        $proof = $_SESSION['social_sensitive_reauth'] ?? null;
        if (!is_array($proof)
            || ($proof['account_id'] ?? null) !== ($account['account_id'] ?? null)
            || ($proof['purpose'] ?? null) !== $purpose
            || !is_int($proof['verified_at'] ?? null)
            || time() - $proof['verified_at'] > 300) {
            return false;
        }
        unset($_SESSION['social_sensitive_reauth']);
        return true;
    }
}
