<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();

use App\Core\App;
use App\Services\Accounts\AccountRepository;
use App\Services\Accounts\AccountService;
use App\Services\Accounts\SocialAccountService;

function accountBackupWorkerAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$destination = $argv[1] ?? '';
if ($destination === '' || !is_dir($destination)) {
    throw new RuntimeException('Restored application storage is unavailable.');
}
foreach ([
    'APP_ENV' => 'testing',
    'APP_DEBUG' => 'false',
    'BOARDPREP_ACCOUNTS_ENABLED' => 'true',
    'DB_DRIVER' => 'json',
    'DB_SQLITE_PATH' => $destination . '/runtime/account-restore-auth.sqlite',
    'APP_STORAGE_PATH' => $destination,
    'APP_SESSION_PATH' => $destination . '/sessions',
] as $key => $value) {
    putenv($key . '=' . $value);
    $_ENV[$key] = $value;
}

$input = json_decode((string) stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
App::boot();
$repository = new AccountRepository();
$account = $repository->findById((string) ($input['account_id'] ?? ''));
accountBackupWorkerAssert(is_array($account)
    && ($account['learner_id'] ?? null) === ($input['learner_id'] ?? null)
    && ($account['username'] ?? null) === ($input['username'] ?? null)
    && ($account['social_identities'] ?? []) === ($input['social_identities'] ?? [])
    && ($account['recovery_code_hashes'] ?? []) === ($input['recovery_code_hashes'] ?? []),
    'Restored account identity or credential metadata does not match the archive.');

$service = new AccountService($repository);
$password = $input['password'] ?? null;
$passwordResult = 'not-applicable';
if (is_string($password)) {
    accountBackupWorkerAssert($service->signIn((string) $input['username'], $password),
        'Restored password account could not authenticate.');
    $passwordResult = 'authenticated';
}

$social = new SocialAccountService($repository);
$providerCount = 0;
foreach ((array) ($input['social_identities'] ?? []) as $identity) {
    $authenticated = $social->authenticate((string) ($identity['provider'] ?? ''), (string) ($identity['subject'] ?? ''));
    accountBackupWorkerAssert(is_array($authenticated)
        && ($authenticated['account_id'] ?? null) === ($input['account_id'] ?? null)
        && ($authenticated['learner_id'] ?? null) === ($input['learner_id'] ?? null),
        'Restored provider identity could not authenticate to its original learner account.');
    $providerCount++;
}

$recoveryCode = (string) ($input['recovery_code'] ?? '');
$newPassword = (string) ($input['new_password'] ?? '');
accountBackupWorkerAssert($recoveryCode !== '' && $newPassword !== '', 'Synthetic recovery credentials are missing.');
accountBackupWorkerAssert($service->recover((string) $input['username'], $recoveryCode, $newPassword),
    'Restored one-time recovery code could not set a new password.');
accountBackupWorkerAssert(!$service->recover((string) $input['username'], $recoveryCode, $newPassword . ' replay'),
    'Restored one-time recovery code was accepted twice.');
accountBackupWorkerAssert($service->signIn((string) $input['username'], $newPassword),
    'Recovered restored account could not authenticate with its new password.');

$restored = $repository->findById((string) $input['account_id']);
$recoveryHash = hash('sha256', AccountService::normalizeRecoveryCode($recoveryCode));
accountBackupWorkerAssert(is_array($restored)
    && !in_array($recoveryHash, (array) ($restored['recovery_code_hashes'] ?? []), true)
    && count((array) ($restored['recovery_code_hashes'] ?? [])) === max(0, count((array) ($input['recovery_code_hashes'] ?? [])) - 1),
    'Restored recovery credential hash was not consumed exactly once.');

$providerAfterRecoveryCount = 0;
foreach ((array) ($input['social_identities'] ?? []) as $identity) {
    $authenticated = $social->authenticate((string) ($identity['provider'] ?? ''), (string) ($identity['subject'] ?? ''));
    accountBackupWorkerAssert(is_array($authenticated)
        && ($authenticated['account_id'] ?? null) === ($input['account_id'] ?? null),
        'Restored provider authentication stopped working after recovery.');
    $providerAfterRecoveryCount++;
}

echo json_encode([
    'account_identity' => 'preserved',
    'original_password' => $passwordResult,
    'provider_authentications' => $providerCount,
    'recovery_code_consumed_once' => true,
    'recovered_password' => true,
    'provider_authentication_after_recovery' => $providerAfterRecoveryCount,
    'recovery_hash_count' => count((array) ($restored['recovery_code_hashes'] ?? [])),
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
