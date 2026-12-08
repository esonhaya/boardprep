<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();

use App\Core\App;
use App\Services\Accounts\AccountBackupCrypto;
use App\Services\Accounts\AccountBackupService;
use App\Services\Accounts\AccountDeletionService;
use App\Services\Accounts\AccountRepository;
use App\Services\Accounts\AccountRestoreService;
use App\Services\Accounts\AccountService;
use App\Services\Accounts\SocialAccountService;

function accountBackupAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function accountBackupThrows(callable $operation, string $category): void
{
    try {
        $operation();
    } catch (RuntimeException $exception) {
        accountBackupAssert(str_contains($exception->getMessage(), $category), 'Expected ' . $category . ', received a different safe failure.');
        return;
    }
    throw new RuntimeException('Expected failure ' . $category . ' did not occur.');
}

function accountBackupWritePayloadFixture(string $path, array $payload, string $passphrase): void
{
    $plaintext = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    try {
        $envelope = AccountBackupCrypto::encrypt($plaintext, $passphrase);
    } finally {
        if ($plaintext !== '' && function_exists('sodium_memzero')) {
            sodium_memzero($plaintext);
        }
    }
    file_put_contents($path, json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    chmod($path, 0600);
}

function accountBackupPayloadProfile(int $version, array $account, array $collections): array
{
    $counts = [];
    $schemas = [];
    foreach ($collections as $name => $records) {
        $counts[$name] = count($records);
        $schemas[$name] = 1;
    }
    $counts['credential_profile'] = 1;
    $schemas['credential_profile'] = $version;
    return [
        'payload_schema_version' => $version,
        'manifest' => [
            'format' => 'boardprep-account-backup-payload-v' . $version,
            'created_at' => gmdate(DATE_ATOM),
            'included_collections' => [...array_keys($collections), 'credential_profile'],
            'record_counts' => $counts,
            'collection_schema_versions' => $schemas,
            'excluded' => [],
        ],
        'account' => $account,
        'collections' => $collections,
    ];
}

function accountBackupTreeHashes(string $root): array
{
    $hashes = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($iterator as $entry) {
        if (!$entry->isFile() && !$entry->isLink()) continue;
        $relative = substr($entry->getPathname(), strlen(rtrim($root, DIRECTORY_SEPARATOR)) + 1);
        $hashes[$relative] = $entry->isLink()
            ? 'link:' . (string) readlink($entry->getPathname())
            : hash_file('sha256', $entry->getPathname());
    }
    ksort($hashes, SORT_STRING);
    return $hashes;
}

function accountBackupAuthenticateRestoredProfile(
    string $destination,
    array $original,
    ?string $password,
    string $recoveryCode,
    string $newPassword
): void {
    $worker = __DIR__ . '/AccountBackupRestoreAuthWorker.php';
    $payload = json_encode([
        'account_id' => $original['account_id'],
        'learner_id' => $original['learner_id'],
        'username' => $original['username'],
        'password' => $password,
        'recovery_code' => $recoveryCode,
        'new_password' => $newPassword,
        'social_identities' => array_values((array) ($original['social_identities'] ?? [])),
        'recovery_code_hashes' => array_values((array) ($original['recovery_code_hashes'] ?? [])),
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $pipes = [];
    $process = proc_open([PHP_BINARY, $worker, $destination], [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ], $pipes);
    accountBackupAssert(is_resource($process), 'Could not start isolated restored-account authentication worker.');
    fwrite($pipes[0], $payload);
    fclose($pipes[0]);
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    accountBackupAssert($status === 0, 'Restored-account authentication worker failed: ' . trim($stderr . "\n" . $stdout));
    $result = json_decode($stdout, true, 16, JSON_THROW_ON_ERROR);
    accountBackupAssert(($result['account_identity'] ?? null) === 'preserved'
        && ($result['original_password'] ?? null) === ($password === null ? 'not-applicable' : 'authenticated')
        && ($result['provider_authentications'] ?? null) === count((array) ($original['social_identities'] ?? []))
        && ($result['recovery_code_consumed_once'] ?? null) === true
        && ($result['recovered_password'] ?? null) === true
        && ($result['provider_authentication_after_recovery'] ?? null) === count((array) ($original['social_identities'] ?? []))
        && ($result['recovery_hash_count'] ?? null) === max(0, count((array) ($original['recovery_code_hashes'] ?? [])) - 1),
        'Restored synthetic authentication, one-time recovery, or provider identity checks failed.');
}

function accountBackupExerciseRestoredProfile(
    string $destination,
    array $original,
    ?string $password,
    array $recoveryCodes,
    string $storageRoot,
    array $sourceHashes,
    string $newPassword
): void {
    $restoredRepository = new AccountRepository($destination . '/private/learner-accounts');
    $restored = $restoredRepository->findById((string) $original['account_id']);
    accountBackupAssert(is_array($restored)
        && ($restored['account_id'] ?? null) === $original['account_id']
        && ($restored['learner_id'] ?? null) === $original['learner_id']
        && ($restored['username'] ?? null) === $original['username'],
        'Isolated restore did not preserve account and learner identity.');
    accountBackupAssert(($restored['password_hash'] ?? null) === ($original['password_hash'] ?? null)
        && ($restored['recovery_code_hashes'] ?? null) === ($original['recovery_code_hashes'] ?? null)
        && ($restored['social_identities'] ?? []) === ($original['social_identities'] ?? []),
        'Isolated restore did not preserve password, recovery hashes, and exact provider identities.');

    $identities = array_values((array) ($restored['social_identities'] ?? []));
    if ($password === null) {
        accountBackupAssert(($restored['password_hash'] ?? null) === null && count($identities) === 1,
            'A social-only archive did not retain exactly its original provider authentication method.');
        accountBackupAssert($restoredRepository->unlinkProviderIdentity(
            (string) $restored['account_id'],
            (string) ($identities[0]['provider'] ?? '')
        ) === 'last_auth_method', 'Restored social-only account allowed removal of its last authentication method.');
    }
    $recoveryCode = (string) ($recoveryCodes[0] ?? '');
    accountBackupAssert($recoveryCode !== '', 'Synthetic account fixture has no one-time recovery code.');
    $recoveryHash = hash('sha256', AccountService::normalizeRecoveryCode($recoveryCode));
    accountBackupAssert(in_array($recoveryHash, (array) ($restored['recovery_code_hashes'] ?? []), true),
        'Restored recovery hash was not preserved before authentication.');
    accountBackupAuthenticateRestoredProfile($destination, $original, $password, $recoveryCode, $newPassword);
    accountBackupAssert(accountBackupTreeHashes($storageRoot) === $sourceHashes,
        'Encrypted restore or restored authentication changed source application storage.');
}

$fixture = sys_get_temp_dir() . '/boardprep-account-backup-' . bin2hex(random_bytes(8));
$storage = $fixture . '/storage';
$driver = strtolower(trim((string) (getenv('BOARDPREP_BACKUP_TEST_DRIVER') ?: 'json')));
if (!in_array($driver, ['json', 'sqlite'], true)) {
    throw new RuntimeException('BOARDPREP_BACKUP_TEST_DRIVER must be json or sqlite.');
}
$sqlitePath = $storage . '/runtime/account-backup-test.sqlite';
$private = $fixture . '/private';
$sessions = $fixture . '/sessions';
$restoreParent = $private . '/restore';
mkdir($storage, 0700, true);
mkdir($private, 0700, true);
mkdir($sessions, 0700, true);
mkdir($restoreParent, 0700, true);
foreach ([
    'APP_ENV' => 'testing',
    'APP_DEBUG' => 'false',
    'BOARDPREP_ACCOUNTS_ENABLED' => 'true',
    'DB_DRIVER' => $driver,
    'DB_SQLITE_PATH' => $sqlitePath,
    'APP_STORAGE_PATH' => $storage,
    'APP_SESSION_PATH' => $sessions,
] as $key => $value) {
    putenv($key . '=' . $value);
    $_ENV[$key] = $value;
}
App::boot();

try {
    $passphrase = 'Batch693 synthetic fixture backup passphrase';
    $schemaTimestamp = gmdate(DATE_ATOM);
    $schemaRecoveryHash = hash('sha256', 'synthetic-schema-recovery-code');
    $schemaAccountId = 'account-' . str_repeat('a', 32);
    $schemaLearnerId = 'account-learner-' . str_repeat('b', 32);
    $schemaPasswordHash = password_hash('Synthetic legacy account password', PASSWORD_DEFAULT);
    $legacySchemaAccount = [
        'account_id' => $schemaAccountId,
        'learner_id' => $schemaLearnerId,
        'username' => 'synthetic-legacy',
        'password_hash' => $schemaPasswordHash,
        'created_at' => $schemaTimestamp,
        'updated_at' => $schemaTimestamp,
        'auth_version' => 1,
        'status' => 'active',
        'preferences' => [],
        'recovery_code_hashes' => [$schemaRecoveryHash],
    ];
    $legacySchemaPayload = accountBackupPayloadProfile(1, $legacySchemaAccount, [
        'quiz_attempts' => [],
        'weakness_summaries' => [],
        'flashcard_reviews' => [],
    ]);
    AccountRestoreService::validatePayload($legacySchemaPayload);
    $socialOnlySchemaAccount = array_replace($legacySchemaAccount, [
        'password_hash' => null,
        'social_identities' => [
            ['provider' => 'google', 'subject' => 'synthetic-schema-google', 'linked_at' => $schemaTimestamp],
            ['provider' => 'facebook', 'subject' => 'synthetic-schema-facebook', 'linked_at' => $schemaTimestamp],
        ],
    ]);
    $socialSchemaPayload = accountBackupPayloadProfile(2, $socialOnlySchemaAccount, [
        'quiz_attempts' => [],
        'exam_drafts' => [],
        'weakness_summaries' => [],
        'flashcard_reviews' => [],
        'learner_notes' => [],
        'question_issue_reports' => [],
        'study_calendar' => [],
    ]);
    AccountRestoreService::validatePayload($socialSchemaPayload);
    $duplicateProviderPayload = $socialSchemaPayload;
    $duplicateProviderPayload['account']['social_identities'][1]['provider'] = 'google';
    accountBackupThrows(static fn() => AccountRestoreService::validatePayload($duplicateProviderPayload), 'RESTORE_CREDENTIAL_INVALID');
    $identityFreeSocialPayload = $socialSchemaPayload;
    $identityFreeSocialPayload['account']['social_identities'] = [];
    accountBackupThrows(static fn() => AccountRestoreService::validatePayload($identityFreeSocialPayload), 'RESTORE_CREDENTIAL_INVALID');
    echo "[PASS] Non-Sodium restore schema contracts accept legacy password-only and current multi-provider social-only profiles while rejecting invalid identity sets.\n";

    $password = 'Batch693 synthetic backup account password';
    $registered = (new AccountService())->register('batch693-backup', $password);
    $repository = new AccountRepository();
    $account = $repository->findByUsername('batch693-backup');
    accountBackupAssert(is_array($registered['account']) && is_array($account), 'Synthetic backup account could not be created.');
    accountBackupAssert($repository->linkProviderIdentity(
        (string) $account['account_id'], 'google', 'synthetic-google-subject-776', gmdate(DATE_ATOM)
    ) === 'linked', 'Synthetic linked provider identity was not added to the backup fixture.');
    accountBackupAssert($repository->linkProviderIdentity(
        (string) $account['account_id'], 'facebook', 'synthetic-facebook-subject-776', gmdate(DATE_ATOM)
    ) === 'linked', 'Synthetic second provider identity was not linked to the password account.');
    $account = $repository->findByUsername('batch693-backup');
    accountBackupAssert(is_array($account) && count((array) ($account['social_identities'] ?? [])) === 2,
        'The linked password account did not retain both supported provider identities.');
    echo "[PASS] Synthetic password account linked distinct Google and Facebook identities while preserving its account and learner identities (storage driver={$driver}).\n";

    $facebookPassword = 'Batch693 synthetic Facebook backup password';
    $facebookPasswordRegistration = (new AccountService())->register('batch693-facebook-backup', $facebookPassword);
    $facebookPasswordAccount = $repository->findByUsername('batch693-facebook-backup');
    accountBackupAssert(is_array($facebookPasswordAccount)
        && $repository->linkProviderIdentity(
            (string) $facebookPasswordAccount['account_id'], 'facebook', 'synthetic-facebook-password-subject', gmdate(DATE_ATOM)
        ) === 'linked', 'Synthetic Facebook-linked password account could not be created.');
    $facebookPasswordAccount = $repository->findByUsername('batch693-facebook-backup');
    accountBackupAssert($repository->linkProviderIdentity(
        (string) $facebookPasswordAccount['account_id'], 'facebook', 'synthetic-facebook-subject-776', gmdate(DATE_ATOM)
    ) === 'provider_already_linked', 'A Facebook-linked account accepted a second Facebook authentication method.');
    echo "[PASS] Facebook-linked password account rejects a second Facebook identity (storage driver={$driver}).\n";

    $socialService = new SocialAccountService($repository);
    $googleOnly = $socialService->authenticate('google', 'synthetic-google-only-subject');
    $facebookOnly = $socialService->authenticate('facebook', 'synthetic-facebook-only-subject');
    accountBackupAssert(is_array($googleOnly) && is_array($facebookOnly)
        && ($googleOnly['password_hash'] ?? null) === null
        && ($facebookOnly['password_hash'] ?? null) === null,
        'Synthetic Google-only or Facebook-only account could not be created.');
    $googleOnlyRecoveryCodes = (array) ($googleOnly['social_registration_recovery_codes'] ?? []);
    $facebookOnlyRecoveryCodes = (array) ($facebookOnly['social_registration_recovery_codes'] ?? []);
    $googleOnlyAccount = $repository->findById((string) $googleOnly['account_id']);
    $facebookOnlyAccount = $repository->findById((string) $facebookOnly['account_id']);
    accountBackupAssert(is_array($googleOnlyAccount) && is_array($facebookOnlyAccount),
        'Synthetic social-only account records were not persisted.');
    $duplicateFacebookResult = $repository->linkProviderIdentity(
        (string) $googleOnlyAccount['account_id'], 'facebook', 'synthetic-facebook-subject-776', gmdate(DATE_ATOM)
    );
    $facebookSubjectOwner = $repository->findByProviderIdentity('facebook', 'synthetic-facebook-subject-776');
    $googleOnlyAfterDuplicate = $repository->findById((string) $googleOnlyAccount['account_id']);
    accountBackupAssert($duplicateFacebookResult === 'identity_in_use'
        && ($facebookSubjectOwner['account_id'] ?? null) === $account['account_id']
        && count((array) ($googleOnlyAfterDuplicate['social_identities'] ?? [])) === 1
        && (($googleOnlyAfterDuplicate['social_identities'][0]['provider'] ?? null) === 'google'),
        'A Facebook subject already owned by another account was transferred or linked twice.');
    echo "[PASS] Duplicate Facebook subject is rejected as identity_in_use and its original account owner remains unchanged (storage driver={$driver}).\n";

    $legacyPassword = 'Batch693 synthetic legacy archive password';
    $legacyRegistration = (new AccountService())->register('batch693-legacy-backup', $legacyPassword);
    $legacyAccount = $repository->findByUsername('batch693-legacy-backup');
    accountBackupAssert(is_array($legacyAccount) && is_array($legacyRegistration['account']),
        'Synthetic legacy password-only account could not be created.');
    accountBackupAssert(($legacyAccount['social_identities'] ?? []) === [],
        'Legacy password-only account fixture unexpectedly has a provider identity.');
    echo "[PASS] Synthetic Google-only, Facebook-only, and legacy password-only account fixtures were created (storage driver={$driver}).\n";

    if (!AccountBackupCrypto::available()) {
        accountBackupThrows(
            static fn() => AccountBackupCrypto::encrypt('synthetic', $passphrase),
            'DEPENDENCY_MISSING'
        );
        echo "[PASS] ext-sodium is unavailable in this PHP runtime and account backup fails closed with DEPENDENCY_MISSING (storage driver={$driver}); encrypted scenarios did not execute.\n";
        return;
    }
    $learnerId = (string) $account['learner_id'];
    App::storage()->create('attempts', [
        'id' => 'batch693-backup-attempt',
        'user_id' => $learnerId,
        'session_id' => 'synthetic-private-quiz-session',
        'question_ids' => [101, 102],
        'score' => 1,
        'total' => 2,
    ]);
    $syntheticDraftId = 'exam-draft-' . str_repeat('b', 32);
    App::storage()->create('exam-drafts', [
        'id' => $syntheticDraftId,
        'schema_version' => 1,
        'state' => 'in_progress',
        'user_id' => $learnerId,
        'quiz_session' => [
            'board' => 'LET',
            'subject' => '*',
            'topics' => [],
            'mode' => 'exam',
            'session_type' => 'exam_simulation',
            'timer_mode' => 'untimed',
            'time_limit_minutes' => 0,
            'time_limit_seconds' => 0,
            'deadline_epoch' => null,
            'time_expired' => false,
            'let_variant' => null,
            'difficulty' => 'mixed',
            'requested_question_count' => 1,
            'question_count' => 1,
            'started_at' => gmdate(DATE_ATOM),
        ],
        'active_quiz_session_id' => 'quiz-abcdef0123456789',
        'question_ids' => ['synthetic-backup-draft-question'],
        'choice_counts' => ['synthetic-backup-draft-question' => 4],
        'answers' => ['synthetic-backup-draft-question' => 'A'],
        'current_question' => 0,
        'review_flags' => [],
        'exam_answer_revision' => 1,
        'revision' => 2,
        'created_at' => gmdate(DATE_ATOM),
        'updated_at' => gmdate(DATE_ATOM),
    ]);
    App::storage()->create('weakness', [
        'id' => $learnerId . '|backup-topic',
        'user_id' => $learnerId,
        'topic' => 'synthetic-backup-topic',
        'wrong' => 1,
        'correct' => 0,
    ]);
    App::storage()->create('flashcard_state', [
        'id' => $learnerId . '|backup-card',
        'user_id' => $learnerId,
        'card_key' => 'synthetic-backup-card',
        'review_count' => 3,
        'state' => 'review',
    ]);
    App::storage()->create('learner-question-reports', [
        'id' => 'qir-' . str_repeat('c', 32),
        'user_id' => $learnerId,
        'question_id' => 'synthetic-backup-question',
        'question_version_sha256' => hash('sha256', 'synthetic-backup-question'),
        'board_id' => 'LET',
        'subject_id' => 'English',
        'type' => 'SOURCE_CONCERN',
        'description' => 'Synthetic concern for isolated backup regression.',
        'status' => 'RESOLVED',
        'created_at' => gmdate(DATE_ATOM),
        'status_changed_at' => gmdate(DATE_ATOM),
    ]);
    App::storage()->create('learner-study-plans', [
        'id' => 'study-plan-' . substr(hash('sha256', $learnerId), 0, 32),
        'user_id' => $learnerId,
        'schema_version' => 1,
        'revision' => 1,
        'configuration' => ['board_id' => 'let'],
        'sessions' => [],
    ]);

    $backupPath = $private . '/account-one.bpk';
    $backupPathTwo = $private . '/account-two.bpk';
    $backup = new AccountBackupService();
    $created = $backup->create($account['account_id'], $backupPath, $passphrase);
    $backup->create($account['account_id'], $backupPathTwo, $passphrase);
    $archive = (string) file_get_contents($backupPath);
    $archiveTwo = (string) file_get_contents($backupPathTwo);
    $profileCases = [
        'facebook-linked-password' => [
            'account' => $facebookPasswordAccount,
            'password' => $facebookPassword,
            'recovery_codes' => (array) ($facebookPasswordRegistration['recovery_codes'] ?? []),
        ],
        'google-only' => [
            'account' => $googleOnlyAccount,
            'password' => null,
            'recovery_codes' => $googleOnlyRecoveryCodes,
        ],
        'facebook-only' => [
            'account' => $facebookOnlyAccount,
            'password' => null,
            'recovery_codes' => $facebookOnlyRecoveryCodes,
        ],
    ];
    $profileArchives = [];
    foreach ($profileCases as $profileName => $profile) {
        $profileAccount = $profile['account'];
        $profileBackupPath = $private . '/' . $profileName . '.bpk';
        $backup->create((string) $profileAccount['account_id'], $profileBackupPath, $passphrase);
        $profileArchive = (string) file_get_contents($profileBackupPath);
        $profileVerified = $backup->verify($profileBackupPath, $passphrase);
        $profilePayload = AccountBackupCrypto::decrypt($profileArchive, $passphrase);
        accountBackupAssert(($profileVerified['schema_version'] ?? null) === 2
            && ($profilePayload['account']['account_id'] ?? null) === $profileAccount['account_id']
            && ($profilePayload['account']['learner_id'] ?? null) === $profileAccount['learner_id']
            && ($profilePayload['account']['recovery_code_hashes'] ?? null) === ($profileAccount['recovery_code_hashes'] ?? null)
            && ($profilePayload['account']['social_identities'] ?? null) === ($profileAccount['social_identities'] ?? null),
            'Encrypted ' . $profileName . ' archive omitted stable identities, recovery hashes, or provider links.');
        $profileSecrets = array_merge(
            array_values((array) $profile['recovery_codes']),
            array_values(array_filter([
                $profile['password'],
                $profileAccount['password_hash'] ?? null,
                $profileAccount['account_id'] ?? null,
                $profileAccount['learner_id'] ?? null,
            ], 'is_string')),
            array_values(array_map(static fn(array $identity): string => (string) $identity['subject'], (array) ($profileAccount['social_identities'] ?? [])))
        );
        foreach ($profileSecrets as $secret) {
            accountBackupAssert($secret === '' || !str_contains($profileArchive, $secret),
                'Encrypted ' . $profileName . ' archive exposed a credential, recovery code, identity, or provider subject.');
        }
        $profileArchives[$profileName] = ['path' => $profileBackupPath, 'archive' => $profileArchive, 'payload' => $profilePayload];
        echo "[PASS] Sodium encrypted {$profileName} profile preserves stable identities and recovery hashes without exposing fixture secrets (storage driver={$driver}).\n";
    }
    accountBackupAssert($archive !== $archiveTwo, 'Independent backups reused identical encrypted data, salt, or nonce.');
    $envelopeOne = json_decode($archive, true, 32, JSON_THROW_ON_ERROR);
    $envelopeTwo = json_decode($archiveTwo, true, 32, JSON_THROW_ON_ERROR);
    accountBackupAssert(($envelopeOne['crypto']['salt'] ?? null) !== ($envelopeTwo['crypto']['salt'] ?? null)
        && ($envelopeOne['crypto']['nonce'] ?? null) !== ($envelopeTwo['crypto']['nonce'] ?? null),
        'Independent backups did not receive independent KDF salts and AEAD nonces.');
    accountBackupAssert((fileperms($backupPath) & 0077) === 0, 'Encrypted archive permissions are not owner-only.');
    foreach (array_merge(
        [$password, (string) $account['password_hash'], $learnerId, 'synthetic-private-quiz-session', 'synthetic-google-subject-776', 'synthetic-facebook-subject-776'],
        (array) $registered['recovery_codes']
    ) as $secret) {
        accountBackupAssert(!str_contains($archive, $secret), 'Encrypted account archive exposed plaintext credential or learner data.');
    }
    accountBackupAssert(($created['record_counts']['quiz_attempts'] ?? null) === 1
        && ($created['record_counts']['exam_drafts'] ?? null) === 1
        && ($created['record_counts']['weakness_summaries'] ?? null) === 1
        && ($created['record_counts']['flashcard_reviews'] ?? null) === 1
        && ($created['record_counts']['question_issue_reports'] ?? null) === 1
        && ($created['record_counts']['study_calendar'] ?? null) === 1,
        'Encrypted backup inventory omitted owned records.');
    $verified = $backup->verify($backupPath, $passphrase);
    accountBackupAssert(($verified['record_counts']['credential_profile'] ?? null) === 1, 'Encrypted backup manifest did not verify.');
    accountBackupThrows(static fn() => $backup->verify($backupPath, 'incorrect synthetic fixture passphrase'), 'BACKUP_AUTHENTICATION_FAILED');

    $envelope = json_decode($archive, true, 32, JSON_THROW_ON_ERROR);
    $ciphertext = base64_decode($envelope['payload'], true);
    accountBackupAssert(is_string($ciphertext) && strlen($ciphertext) > 32, 'Encrypted archive ciphertext was unexpectedly short.');
    $ciphertext[strlen($ciphertext) - 1] = chr(ord($ciphertext[strlen($ciphertext) - 1]) ^ 1);
    $envelope['payload'] = base64_encode($ciphertext);
    $tamperedPath = $private . '/tampered.bpk';
    file_put_contents($tamperedPath, json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    chmod($tamperedPath, 0600);
    accountBackupThrows(static fn() => $backup->verify($tamperedPath, $passphrase), 'BACKUP_AUTHENTICATION_FAILED');

    $truncatedPath = $private . '/truncated.bpk';
    file_put_contents($truncatedPath, substr($archive, 0, -29));
    chmod($truncatedPath, 0600);
    accountBackupThrows(static fn() => $backup->verify($truncatedPath, $passphrase), 'BACKUP_FORMAT_UNSUPPORTED');
    $unsupportedEnvelope = json_decode($archive, true, 32, JSON_THROW_ON_ERROR);
    $unsupportedEnvelope['schema_version'] = 99;
    $unsupportedPath = $private . '/unsupported.bpk';
    file_put_contents($unsupportedPath, json_encode($unsupportedEnvelope, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    chmod($unsupportedPath, 0600);
    accountBackupThrows(static fn() => $backup->verify($unsupportedPath, $passphrase), 'BACKUP_FORMAT_UNSUPPORTED');

    $headerTamper = json_decode($archive, true, 32, JSON_THROW_ON_ERROR);
    $headerTamper['crypto']['nonce'] = base64_encode(str_repeat("\0", SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES));
    $headerTamperPath = $private . '/header-tampered.bpk';
    file_put_contents($headerTamperPath, json_encode($headerTamper, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    chmod($headerTamperPath, 0600);
    accountBackupThrows(static fn() => $backup->verify($headerTamperPath, $passphrase), 'BACKUP_AUTHENTICATION_FAILED');

    $decodedPayload = AccountBackupCrypto::decrypt($archive, $passphrase);
    accountBackupAssert(($decodedPayload['payload_schema_version'] ?? null) === 2
        && ($decodedPayload['account']['social_identities'][0]['provider'] ?? null) === 'google'
        && ($decodedPayload['account']['social_identities'][0]['subject'] ?? null) === 'synthetic-google-subject-776'
        && ($decodedPayload['account']['social_identities'][1]['provider'] ?? null) === 'facebook'
        && ($decodedPayload['account']['social_identities'][1]['subject'] ?? null) === 'synthetic-facebook-subject-776'
        && ($decodedPayload['account']['password_hash'] ?? null) === $account['password_hash']
        && ($decodedPayload['account']['recovery_code_hashes'] ?? null) === $account['recovery_code_hashes'],
        'Encrypted backup did not preserve both linked providers, password hash, and recovery hashes under the current credential schema.');
    echo "[PASS] Sodium encrypted linked-password profile preserves Google and Facebook subjects, stable account/learner IDs, and recovery credential hashes (storage driver={$driver}).\n";

    $legacyAccountFields = array_intersect_key($legacyAccount, array_flip([
        'account_id', 'learner_id', 'username', 'password_hash', 'created_at', 'updated_at',
        'auth_version', 'status', 'preferences', 'recovery_code_hashes',
    ]));
    $legacyPayload = accountBackupPayloadProfile(1, $legacyAccountFields, [
        'quiz_attempts' => [],
        'weakness_summaries' => [],
        'flashcard_reviews' => [],
    ]);
    $legacyArchivePath = $private . '/legacy-password-only.bpk';
    accountBackupWritePayloadFixture($legacyArchivePath, $legacyPayload, $passphrase);
    $legacyArchive = (string) file_get_contents($legacyArchivePath);
    $legacyVerified = $backup->verify($legacyArchivePath, $passphrase);
    accountBackupAssert(($legacyVerified['schema_version'] ?? null) === 1
        && !array_key_exists('social_identities', (array) $legacyPayload['account']),
        'The encrypted legacy password-only archive was not accepted as schema version 1.');
    echo "[PASS] Sodium encrypted legacy password-only schema-v1 archive verifies and excludes provider identities (storage driver={$driver}).\n";
    foreach (array_merge((array) $legacyRegistration['recovery_codes'], [
        $legacyPassword,
        (string) $legacyAccount['password_hash'],
        (string) $legacyAccount['account_id'],
        (string) $legacyAccount['learner_id'],
    ]) as $secret) {
        accountBackupAssert(!str_contains($legacyArchive, $secret), 'Legacy encrypted archive exposed plaintext credentials or recovery codes.');
    }
    $archivedDraft = $decodedPayload['collections']['exam_drafts'][0] ?? null;
    accountBackupAssert(is_array($archivedDraft)
        && ($archivedDraft['id'] ?? null) === $syntheticDraftId
        && ($archivedDraft['answers']['synthetic-backup-draft-question'] ?? null) === 'A'
        && !array_key_exists('active_quiz_session_id', $archivedDraft)
        && !array_key_exists('question', $archivedDraft)
        && !array_key_exists('answer', $archivedDraft)
        && !str_contains($archive, 'quiz-abcdef0123456789'),
        'Encrypted draft backup exposed its active session binding or omitted safe learner answer data.');
    accountBackupAssert(($decodedPayload['manifest']['included_collections'] ?? null) === [
        'quiz_attempts', 'exam_drafts', 'weakness_summaries', 'flashcard_reviews', 'learner_notes', 'question_issue_reports', 'study_calendar', 'credential_profile',
    ], 'Encrypted backup manifest did not match the supported restore inventory.');
    $badManifest = $decodedPayload;
    $badManifest['manifest']['record_counts']['quiz_attempts'] = 99;
    $badManifestPath = $private . '/manifest-mismatch.bpk';
    accountBackupWritePayloadFixture($badManifestPath, $badManifest, $passphrase);
    accountBackupThrows(static fn() => $backup->verify($badManifestPath, $passphrase), 'RESTORE_MANIFEST_MISMATCH');

    $missingCollection = $decodedPayload;
    unset($missingCollection['collections']['flashcard_reviews']);
    $missingCollectionPath = $private . '/missing-collection.bpk';
    accountBackupWritePayloadFixture($missingCollectionPath, $missingCollection, $passphrase);
    accountBackupThrows(static fn() => $backup->verify($missingCollectionPath, $passphrase), 'RESTORE_SCHEMA_UNSUPPORTED');

    $ownershipMismatch = $decodedPayload;
    $ownershipMismatch['collections']['quiz_attempts'][0]['user_id'] = 'account-learner-' . str_repeat('f', 32);
    $ownershipMismatchPath = $private . '/ownership-mismatch.bpk';
    accountBackupWritePayloadFixture($ownershipMismatchPath, $ownershipMismatch, $passphrase);
    accountBackupThrows(static fn() => $backup->verify($ownershipMismatchPath, $passphrase), 'RESTORE_OWNERSHIP_INVALID');

    $outsideWebRoot = dirname(__DIR__, 2) . '/public/batch693-synthetic-account-backup.bpk';
    accountBackupThrows(static fn() => $backup->create($account['account_id'], $outsideWebRoot, $passphrase), 'BACKUP_PATH_UNSAFE');
    $symlinkArchive = $private . '/linked-backup.bpk';
    if (function_exists('symlink') && @symlink($backupPath, $symlinkArchive)) {
        accountBackupThrows(static fn() => $backup->verify($symlinkArchive, $passphrase), 'BACKUP_PATH_UNSAFE');
    }

    $destination = $restoreParent . '/restored-account';
    $restore = new AccountRestoreService();
    $publicRestoreDestination = dirname(__DIR__, 2) . '/public/batch693-synthetic-restore';
    accountBackupThrows(
        static fn() => $restore->restore($backupPath, $publicRestoreDestination, $passphrase, true),
        'RESTORE_PATH_UNSAFE'
    );
    $dryRun = $restore->restore($backupPath, $destination, $passphrase, true);
    accountBackupAssert($dryRun['dry_run'] && !file_exists($destination), 'Restore dry-run modified its destination.');
    accountBackupThrows(
        static fn() => $restore->restore($backupPath, $restoreParent . '/../traversal', $passphrase, true),
        'RESTORE_PATH_UNSAFE'
    );
    $symlinkParent = $private . '/restore-link';
    if (function_exists('symlink') && @symlink($restoreParent, $symlinkParent)) {
        accountBackupThrows(
            static fn() => $restore->restore($backupPath, $symlinkParent . '/linked-destination', $passphrase, true),
            'RESTORE_PATH_UNSAFE'
        );
    }

    $sourceHashes = accountBackupTreeHashes($storage);
    $interrupted = new AccountRestoreService(static function (string $file): void {
        if ($file === 'flashcard_reviews') {
            throw new RuntimeException('synthetic restore interruption');
        }
    });
    accountBackupThrows(static fn() => $interrupted->restore($backupPath, $destination, $passphrase, false, true), 'synthetic restore interruption');
    accountBackupAssert(!file_exists($destination), 'Interrupted restore published a partial destination.');
    accountBackupAssert((glob($restoreParent . '/.boardprep-restore-*') ?: []) === [], 'Interrupted restore left plaintext staging data behind.');
    accountBackupAssert(accountBackupTreeHashes($storage) === $sourceHashes,
        'Interrupted restore changed source application storage.');

    $restored = $restore->restore($backupPath, $destination, $passphrase, false, true);
    accountBackupAssert(!$restored['dry_run'] && is_dir($destination), 'Atomic isolated restore did not commit a destination.');
    accountBackupAssert((fileperms($destination) & 0077) === 0
        && (fileperms($destination . '/private/learner-accounts/accounts.json') & 0077) === 0,
        'Restored directory or credential store is not private.');
    $restoredAccounts = json_decode((string) file_get_contents($destination . '/private/learner-accounts/accounts.json'), true, 64, JSON_THROW_ON_ERROR);
    accountBackupAssert(isset($restoredAccounts['accounts']['batch693-backup'])
        && $restoredAccounts['accounts']['batch693-backup']['learner_id'] === $learnerId
        && $restoredAccounts['accounts']['batch693-backup']['account_id'] === $account['account_id']
        && $restoredAccounts['accounts']['batch693-backup']['password_hash'] === $account['password_hash']
        && $restoredAccounts['accounts']['batch693-backup']['recovery_code_hashes'] === $account['recovery_code_hashes'],
        'Restored credentials, recovery hashes, account identity, or learner identity do not match.');
    accountBackupAssert(($restoredAccounts['accounts']['batch693-backup']['social_identities'][0]['subject'] ?? null) === 'synthetic-google-subject-776',
        'Isolated restore did not preserve the linked social identity.');
    accountBackupAssert(count((array) ($restoredAccounts['accounts']['batch693-backup']['social_identities'] ?? [])) === 2
        && ($restoredAccounts['accounts']['batch693-backup']['social_identities'][1]['subject'] ?? null) === 'synthetic-facebook-subject-776',
        'Isolated restore did not preserve both linked social identities.');
    $restoredDrafts = json_decode((string) file_get_contents($destination . '/exam-drafts.json'), true, 32, JSON_THROW_ON_ERROR);
    accountBackupAssert(count($restoredDrafts) === 1
        && ($restoredDrafts[0]['id'] ?? null) === $syntheticDraftId
        && ($restoredDrafts[0]['active_quiz_session_id'] ?? null) === ''
        && ($restoredDrafts[0]['answers']['synthetic-backup-draft-question'] ?? null) === 'A',
        'Restored unfinished draft did not require a fresh authenticated session claim.');
    $restoredReports = json_decode((string) file_get_contents($destination . '/learner-question-reports.json'), true, 32, JSON_THROW_ON_ERROR);
    accountBackupAssert(count($restoredReports) === 1
        && ($restoredReports[0]['question_id'] ?? null) === 'synthetic-backup-question'
        && ($restoredReports[0]['status'] ?? null) === 'SUBMITTED',
        'Isolated account restore did not preserve the learner report while resetting its local review status.');
    accountBackupThrows(static fn() => $restore->restore($backupPath, $destination, $passphrase, false, true), 'RESTORE_DESTINATION_CONFLICT');
    accountBackupExerciseRestoredProfile(
        $destination,
        $account,
        $password,
        (array) $registered['recovery_codes'],
        $storage,
        $sourceHashes,
        'Recovered Batch693 multi-provider password'
    );

    foreach ($profileCases as $profileName => $profile) {
        $profileDestination = $restoreParent . '/restored-' . $profileName;
        $profileAccount = $profile['account'];
        $profileRestore = $restore->restore(
            $profileArchives[$profileName]['path'],
            $profileDestination,
            $passphrase,
            false,
            true
        );
        accountBackupAssert(!$profileRestore['dry_run'] && is_dir($profileDestination),
            'Atomic encrypted restore failed for profile ' . $profileName . '.');
        accountBackupExerciseRestoredProfile(
            $profileDestination,
            $profileAccount,
            $profile['password'],
            (array) $profile['recovery_codes'],
            $storage,
            $sourceHashes,
            'Recovered Batch693 ' . str_replace('-', ' ', $profileName) . ' password'
        );
        echo "[PASS] Sodium restored {$profileName} profile preserves authentication methods, consumes recovery once, authenticates synthetically, and leaves source storage unchanged (storage driver={$driver}).\n";
    }

    $legacyDestination = $restoreParent . '/restored-legacy-password-only';
    $legacyRestore = $restore->restore($legacyArchivePath, $legacyDestination, $passphrase, false, true);
    accountBackupAssert(($legacyRestore['schema_version'] ?? null) === 1
        && !$legacyRestore['dry_run'] && is_dir($legacyDestination),
        'Legacy password-only archive did not restore atomically as schema version 1.');
    accountBackupExerciseRestoredProfile(
        $legacyDestination,
        $legacyAccount,
        $legacyPassword,
        (array) $legacyRegistration['recovery_codes'],
        $storage,
        $sourceHashes,
        'Recovered Batch693 legacy password'
    );
    echo "[PASS] Sodium restored legacy password-only archive atomically and preserved its account and learner identity (storage driver={$driver}).\n";
    accountBackupAssert(accountBackupTreeHashes($storage) === $sourceHashes,
        'One or more current or legacy restores changed source application storage.');

    $deletionWorker = __DIR__ . '/AccountDeletionRaceWorker.php';
    $workerPipes = [];
    $workerProcess = null;
    $lockProbe = [];
    $racedArchivePath = $private . '/backup-deletion-race.bpk';
    $username = 'batch693-backup';
    $racedBackup = new AccountBackupService(static function () use (&$workerPipes, &$workerProcess, &$lockProbe, $deletionWorker, $username, $password): void {
        $workerProcess = proc_open([PHP_BINARY, $deletionWorker, 'request-delete'], [
            0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
        ], $workerPipes);
        if (!is_resource($workerProcess)) {
            throw new RuntimeException('Could not start synthetic backup/deletion race worker.');
        }
        fwrite($workerPipes[0], $username . "\n" . $password . "\n");
        fclose($workerPipes[0]);
        $lockProbe = [trim((string) fgets($workerPipes[1])), trim((string) fgets($workerPipes[1]))];
    });
    $racedBackup->create((string) $account['account_id'], $racedArchivePath, $passphrase);
    $workerOutput = is_resource($workerProcess) ? (string) stream_get_contents($workerPipes[1]) : '';
    $workerError = is_resource($workerProcess) ? (string) stream_get_contents($workerPipes[2]) : '';
    if (is_resource($workerProcess)) {
        fclose($workerPipes[1]);
        fclose($workerPipes[2]);
        $workerStatus = proc_close($workerProcess);
    } else {
        $workerStatus = 1;
    }
    $workerError = preg_replace('/^WARNING: linker:.*(?:\r?\n|$)/m', '', trim($workerError)) ?? '';
    accountBackupAssert($lockProbe === ['DELETION_REQUEST_ATTEMPTING', 'DELETION_REQUEST_BLOCKED_BY_LIFECYCLE_LOCK'], 'A concurrent deletion request was not blocked while the backup snapshot and archive were committed.');
    accountBackupAssert($workerStatus === 0 && $workerError === '' && str_contains($workerOutput, 'DELETION_REQUESTED'), 'Concurrent deletion request did not resume after backup completion.');
    accountBackupAssert(($repository->findById((string) $account['account_id'])['status'] ?? null) === 'deletion_requested', 'Concurrent deletion request did not persist its locked state.');
    $deletion = (new AccountDeletionService())->process((string) $account['account_id']);
    accountBackupAssert(($deletion['status'] ?? null) === 'deletion_completed', 'Synthetic backup race account did not complete deletion.');
    accountBackupThrows(
        static fn() => $restore->restore($backupPath, $restoreParent . '/restored-after-deletion', $passphrase, true),
        'RESTORE_DELETED_ACCOUNT'
    );

    echo "[PASS] Authenticated encrypted backup uses per-archive salt/nonce, strict permissions, manifest counts, header/tag tamper rejection, and fail-closed schema checks (storage driver={$driver}).\n";
    echo "[PASS] Wrong passphrase, truncation, unsupported version, malformed manifest, missing collection, ownership mismatch, unsafe paths/symlinks, and restore collisions are rejected.\n";
    echo "[PASS] Dry-run is read-only; interrupted staged restore rolls back cleanly and atomic isolated restore preserves its source.\n";
    echo "[PASS] Backup serialization blocks a concurrent deletion request until the archive commits, then a completed deletion tombstone rejects credential restoration.\n";
} finally {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($fixture, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $entry) {
        if ($entry->isDir() && !$entry->isLink()) @rmdir($entry->getPathname());
        else @unlink($entry->getPathname());
    }
    @rmdir($fixture);
    foreach (['APP_ENV','APP_DEBUG','BOARDPREP_ACCOUNTS_ENABLED','DB_DRIVER','APP_STORAGE_PATH','APP_SESSION_PATH'] as $key) {
        putenv($key);
        unset($_ENV[$key]);
    }
}
