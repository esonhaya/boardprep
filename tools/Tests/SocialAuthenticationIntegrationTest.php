<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();

use App\Services\Accounts\AccountRepository;
use App\Services\Accounts\AccountRestoreService;
use App\Services\Accounts\AccountSessionService;
use App\Services\Accounts\FacebookSignedRequestValidator;
use App\Services\Accounts\FacebookTokenClaims;
use App\Services\Accounts\GoogleIdTokenValidator;
use App\Services\Accounts\SocialAccountService;
use App\Services\Accounts\SocialAuthFlowState;
use App\Services\Accounts\SocialOAuthClient;
use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

function socialAuthAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function socialAuthRejects(callable $operation, string $category): void
{
    try {
        $operation();
    } catch (Throwable $exception) {
        socialAuthAssert(str_contains($exception->getMessage(), $category), 'Expected ' . $category . ', received a different failure.');
        return;
    }
    throw new RuntimeException('Expected rejection ' . $category . ' did not occur.');
}

function socialAuthB64(string $value): string
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function socialAuthToken(array $claims, OpenSSLAsymmetricKey $privateKey): string
{
    return JWT::encode($claims, $privateKey, 'RS256', 'synthetic-google-key');
}

function socialAuthSignedRequest(array $payload, string $secret): string
{
    $encoded = socialAuthB64(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    return socialAuthB64(hash_hmac('sha256', $encoded, $secret, true)) . '.' . $encoded;
}

/** @param list<Response> $responses @param list<array<string,mixed>> $history */
function socialAuthMockClient(array $responses, array &$history): Client
{
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));
    return new Client(['handler' => $stack, 'timeout' => 2, 'connect_timeout' => 1]);
}

function socialAuthRunConfigProbe(string $root, array $settings, ?string $provider = null): array|string
{
    $environment = [
        'APP_ENV' => $settings['environment'] ?? 'testing',
        'APP_DEBUG' => 'false',
        'APP_TIMEZONE' => 'UTC',
        'DB_DRIVER' => 'json',
        'APP_STORAGE_PATH' => $root . '/probe-' . bin2hex(random_bytes(4)),
        'BOARDPREP_ACCOUNTS_ENABLED' => $settings['accounts'] ?? 'true',
        'APP_ORIGIN' => $settings['origin'] ?? '',
        'BOARDPREP_GOOGLE_LOGIN_ENABLED' => $settings['google_enabled'] ?? 'false',
        'BOARDPREP_GOOGLE_CLIENT_ID' => $settings['google_id'] ?? '',
        'BOARDPREP_GOOGLE_CLIENT_SECRET' => $settings['google_secret'] ?? '',
        'BOARDPREP_FACEBOOK_LOGIN_ENABLED' => $settings['facebook_enabled'] ?? 'false',
        'BOARDPREP_FACEBOOK_APP_ID' => $settings['facebook_id'] ?? '',
        'BOARDPREP_FACEBOOK_APP_SECRET' => $settings['facebook_secret'] ?? '',
    ];
    $previous = [];
    foreach ($environment as $key => $value) {
        $previous[$key] = getenv($key);
        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
    }
    $command = [PHP_BINARY, __FILE__, '--config-probe'];
    if ($provider !== null) $command[] = $provider;
    $pipes = [];
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Could not start isolated social configuration probe.');
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    foreach ($previous as $key => $value) {
        if ($value === false) {
            putenv($key);
            unset($_ENV[$key]);
        } else {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
    if ($exitCode !== 0) throw new RuntimeException('Social configuration probe failed: ' . trim((string) $stderr));
    if ($provider !== null) return trim((string) $stdout);
    $decoded = json_decode((string) $stdout, true);
    if (!is_array($decoded)) throw new RuntimeException('Social configuration probe returned invalid JSON.');
    return $decoded;
}

if (($argv[1] ?? '') === '--config-probe') {
    \App\Core\App::boot();
    $provider = $argv[2] ?? '';
    if ($provider !== '') {
        $client = new SocialOAuthClient();
        $request = $client->authorizationRequest($provider, str_repeat('a', 64), str_repeat('b', 64));
        echo $request['url'];
    } else {
        echo json_encode([
            'gate' => \App\Services\Accounts\AccountFeatureGate::enabled(),
            'providers' => array_keys(\App\Services\Accounts\SocialAuthConfiguration::enabledProviders()),
        ], JSON_THROW_ON_ERROR);
    }
    exit(0);
}

$root = sys_get_temp_dir() . '/boardprep-social-auth-' . bin2hex(random_bytes(8));
mkdir($root, 0700, true);
mkdir($root . '/accounts', 0700, true);
mkdir($root . '/sessions', 0700, true);
try {
    $incomplete = socialAuthRunConfigProbe($root, [
        'origin' => '', 'google_enabled' => 'true', 'google_id' => 'synthetic-google-client',
        'facebook_enabled' => 'true', 'facebook_id' => '1234567890', 'facebook_secret' => 'synthetic-facebook-secret',
    ]);
    socialAuthAssert(($incomplete['gate'] ?? null) === true && ($incomplete['providers'] ?? null) === [], 'Incomplete provider configuration did not fail closed.');
    $missingSecrets = socialAuthRunConfigProbe($root, [
        'origin' => 'https://social-auth.example.test', 'google_enabled' => 'true', 'google_id' => 'synthetic-google-client',
        'facebook_enabled' => 'true', 'facebook_id' => '1234567890',
    ]);
    socialAuthAssert(($missingSecrets['providers'] ?? null) === [], 'Providers with missing server-side secrets appeared enabled.');
    $disabled = socialAuthRunConfigProbe($root, [
        'origin' => 'https://social-auth.example.test', 'google_id' => 'synthetic-google-client',
        'google_secret' => 'synthetic-google-secret', 'facebook_id' => '1234567890',
        'facebook_secret' => 'synthetic-facebook-secret',
    ]);
    socialAuthAssert(($disabled['providers'] ?? null) === [], 'Disabled providers appeared in the login configuration.');
    $enabledSettings = [
        'origin' => 'https://social-auth.example.test',
        'google_enabled' => 'true', 'google_id' => 'synthetic-google-client', 'google_secret' => 'synthetic-google-secret',
        'facebook_enabled' => 'true', 'facebook_id' => '1234567890', 'facebook_secret' => 'synthetic-facebook-secret',
    ];
    $enabled = socialAuthRunConfigProbe($root, $enabledSettings);
    socialAuthAssert(($enabled['providers'] ?? null) === ['google', 'facebook'], 'Complete enabled providers were not independently exposed.');
    $googleOnlySettings = $enabledSettings;
    $googleOnlySettings['facebook_enabled'] = 'false';
    $googleOnly = socialAuthRunConfigProbe($root, $googleOnlySettings);
    socialAuthAssert(($googleOnly['providers'] ?? null) === ['google'], 'Google configuration was not independent of Facebook configuration.');
    $facebookOnlySettings = $enabledSettings;
    $facebookOnlySettings['google_enabled'] = 'false';
    $facebookOnly = socialAuthRunConfigProbe($root, $facebookOnlySettings);
    socialAuthAssert(($facebookOnly['providers'] ?? null) === ['facebook'], 'Facebook configuration was not independent of Google configuration.');
    $production = socialAuthRunConfigProbe($root, $enabledSettings + ['environment' => 'production', 'accounts' => 'true']);
    socialAuthAssert(($production['gate'] ?? null) === false && ($production['providers'] ?? null) === [], 'Production account/social login gate did not fail closed.');
    $googleUrl = socialAuthRunConfigProbe($root, $enabledSettings, 'google');
    parse_str((string) parse_url($googleUrl, PHP_URL_QUERY), $googleQuery);
    socialAuthAssert(($googleQuery['client_id'] ?? null) === 'synthetic-google-client'
        && ($googleQuery['scope'] ?? null) === 'openid email'
        && ($googleQuery['code_challenge_method'] ?? null) === 'S256'
        && !str_contains((string) ($googleQuery['scope'] ?? ''), 'gmail'), 'Google authorization scopes, callback config, or PKCE contract failed.');
    $facebookUrl = socialAuthRunConfigProbe($root, $enabledSettings, 'facebook');
    parse_str((string) parse_url($facebookUrl, PHP_URL_QUERY), $facebookQuery);
    socialAuthAssert(($facebookQuery['client_id'] ?? null) === '1234567890'
        && ($facebookQuery['scope'] ?? null) === 'public_profile'
        && ($facebookQuery['state'] ?? null) === str_repeat('a', 64)
        && !isset($facebookQuery['code_challenge_method']), 'Facebook authorization scope or state contract failed.');

    mkdir($root . '/app-storage', 0700, true);
    foreach ([
        'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_TIMEZONE' => 'UTC',
        'DB_DRIVER' => 'json', 'APP_STORAGE_PATH' => $root . '/app-storage',
        'APP_SESSION_PATH' => $root . '/sessions', 'BOARDPREP_ACCOUNTS_ENABLED' => 'true',
        'APP_ORIGIN' => $enabledSettings['origin'],
        'BOARDPREP_GOOGLE_LOGIN_ENABLED' => 'true',
        'BOARDPREP_GOOGLE_CLIENT_ID' => $enabledSettings['google_id'],
        'BOARDPREP_GOOGLE_CLIENT_SECRET' => $enabledSettings['google_secret'],
        'BOARDPREP_FACEBOOK_LOGIN_ENABLED' => 'true',
        'BOARDPREP_FACEBOOK_APP_ID' => $enabledSettings['facebook_id'],
        'BOARDPREP_FACEBOOK_APP_SECRET' => $enabledSettings['facebook_secret'],
    ] as $key => $value) {
        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
    }
    \App\Core\App::boot();

    $repository = new AccountRepository($root . '/accounts');
    $social = new SocialAccountService($repository);
    $_SERVER['REMOTE_ADDR'] = '192.0.2.77';
    $google = $social->authenticate('google', 'synthetic-google-subject-001');
    socialAuthAssert(is_array($google)
        && array_key_exists('password_hash', $google) && $google['password_hash'] === null
        && count((array) ($google['social_registration_recovery_codes'] ?? [])) === 8
        && count((array) ($google['recovery_code_hashes'] ?? [])) === 8,
        'Synthetic Google registration did not create an existing-system social account with one-time recovery codes.');
    $returning = $social->authenticate('google', 'synthetic-google-subject-001');
    socialAuthAssert(($returning['account_id'] ?? null) === $google['account_id']
        && !array_key_exists('social_registration_recovery_codes', $returning), 'Returning provider login created a duplicate account or replayed recovery codes.');
    socialAuthAssert(($repository->findByProviderIdentity('google', 'synthetic-google-subject-001')['learner_id'] ?? null) === $google['learner_id'], 'Provider identity did not resolve to the original learner identity.');

    $passwordAccount = [
        'account_id' => 'account-' . str_repeat('a', 32),
        'learner_id' => 'account-learner-' . str_repeat('a', 32),
        'username' => 'synthetic-owner', 'password_hash' => password_hash('synthetic strong password', PASSWORD_DEFAULT),
        'created_at' => gmdate(DATE_ATOM), 'updated_at' => gmdate(DATE_ATOM), 'auth_version' => 1,
        'status' => 'active', 'deletion_requested_at' => null, 'preferences' => [], 'recovery_code_hashes' => [],
        'social_identities' => [],
    ];
    socialAuthAssert($repository->create($passwordAccount), 'Synthetic existing account fixture could not be created.');
    socialAuthAssert($social->link($passwordAccount['account_id'], 'google', 'synthetic-google-subject-002') === 'linked', 'Explicit Google linking to an authenticated existing account failed.');
    socialAuthAssert($social->link($passwordAccount['account_id'], 'google', 'synthetic-google-subject-002') === 'already_linked', 'Repeated link of the same identity was not idempotent.');
    socialAuthAssert($social->link($passwordAccount['account_id'], 'google', 'synthetic-google-subject-003') === 'provider_already_linked', 'A second Google identity replaced an existing linked identity.');
    socialAuthAssert($social->link($passwordAccount['account_id'], 'facebook', 'synthetic-facebook-subject-002') === 'linked', 'Second-provider linking failed.');
    socialAuthAssert($social->unlink($passwordAccount['account_id'], 'google') === 'unlinked', 'Password-confirmable provider disconnection failed.');
    socialAuthAssert(($repository->findById($passwordAccount['account_id'])['learner_id'] ?? null) === $passwordAccount['learner_id'], 'Link or unlink changed the existing learner identity.');
    socialAuthAssert($repository->findByProviderIdentity('google', 'synthetic-google-subject-002') === null, 'Disconnected provider identity still resolves to the account.');
    socialAuthAssert($social->link($passwordAccount['account_id'], 'facebook', 'synthetic-facebook-subject-002') === 'already_linked', 'Existing Facebook identity was not idempotent.');

    $facebook = $social->authenticate('facebook', '900000000002');
    socialAuthAssert(is_array($facebook) && !array_key_exists('email', $facebook), 'Facebook registration unexpectedly depended on email availability.');
    socialAuthAssert($social->unlink($facebook['account_id'], 'facebook') === 'last_auth_method', 'The last usable social authentication method was removable.');
    socialAuthAssert($social->link($facebook['account_id'], 'google', 'synthetic-google-subject-004') === 'linked', 'Social-only second-provider link failed.');
    socialAuthAssert($social->unlink($facebook['account_id'], 'facebook') === 'unlinked', 'Social-only provider disconnection with another method failed.');
    socialAuthAssert(count((array) ($repository->findById($facebook['account_id'])['social_identities'] ?? [])) === 1, 'Provider disconnection removed the account or its remaining authentication method.');

    $accountJson = (string) file_get_contents($root . '/accounts/accounts.json');
    socialAuthAssert(!str_contains($accountJson, 'synthetic-facebook@example.test')
        && !str_contains($accountJson, 'access_token')
        && !str_contains($accountJson, 'refresh_token'), 'Provider email or OAuth tokens were persisted.');

    $sessionFilePath = $root . '/sessions';
    session_save_path($sessionFilePath);
    session_id('socialauth' . bin2hex(random_bytes(8)));
    session_start();
    $sessionAccount = (new SocialAccountService())->authenticate('google', 'synthetic-session-subject');
    socialAuthAssert(is_array($sessionAccount), 'Synthetic session-rotation account was not created.');
    $oldSessionId = session_id();
    AccountSessionService::login($sessionAccount);
    $newSessionId = session_id();
    $safeSessionAccount = AccountSessionService::current();
    socialAuthAssert($newSessionId !== $oldSessionId
        && ($safeSessionAccount['learner_id'] ?? null) === $sessionAccount['learner_id']
        && !isset($safeSessionAccount['social_identities'][0]['subject']),
        'Social authentication did not rotate the session or exposed the provider subject in session identity.');
    $state = str_repeat('c', 64);
    $flow = ['provider' => 'google', 'intent' => 'authenticate', 'nonce' => str_repeat('d', 64), 'code_verifier' => str_repeat('e', 43)];
    socialAuthAssert(SocialAuthFlowState::store($state, $flow), 'OAuth state could not be stored.');
    socialAuthAssert(SocialAuthFlowState::consume($state, 'google') !== null, 'Valid OAuth state was rejected.');
    socialAuthAssert(SocialAuthFlowState::consume($state, 'google') === null, 'Replayed OAuth callback state was accepted.');
    $wrongProviderState = str_repeat('f', 64);
    socialAuthAssert(SocialAuthFlowState::store($wrongProviderState, $flow), 'Wrong-provider OAuth fixture could not be stored.');
    socialAuthAssert(SocialAuthFlowState::consume($wrongProviderState, 'facebook') === null
        && SocialAuthFlowState::consume($wrongProviderState, 'google') === null, 'Wrong-provider state use was not rejected and consumed.');
    $expiredState = str_repeat('1', 64);
    socialAuthAssert(SocialAuthFlowState::store($expiredState, $flow), 'Expired OAuth fixture could not be stored.');
    $_SESSION['boardprep_social_auth_pending'][$expiredState]['expires_at'] = time() - 1;
    socialAuthAssert(SocialAuthFlowState::consume($expiredState, 'google') === null, 'Expired OAuth state was accepted.');
    AccountSessionService::logout();
    session_write_close();

    $rsa = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
    if (!$rsa instanceof OpenSSLAsymmetricKey) throw new RuntimeException('Synthetic RSA provider fixture could not be created.');
    $keyDetails = openssl_pkey_get_details($rsa);
    $jwk = ['kty' => 'RSA', 'kid' => 'synthetic-google-key', 'alg' => 'RS256', 'use' => 'sig',
        'n' => socialAuthB64($keyDetails['rsa']['n']), 'e' => socialAuthB64($keyDetails['rsa']['e'])];
    $now = time();
    $validator = new GoogleIdTokenValidator(static fn(): array => ['keys' => [$jwk]]);
    $googleClaims = [
        'iss' => 'https://accounts.google.com', 'aud' => 'synthetic-google-client',
        'sub' => 'synthetic-google-subject-token', 'exp' => $now + 3600, 'iat' => $now,
        'nonce' => 'synthetic-google-nonce', 'email' => 'synthetic@example.test', 'email_verified' => true,
    ];
    $validGoogleToken = socialAuthToken($googleClaims, $rsa);
    socialAuthAssert(($validator->validate($validGoogleToken, 'synthetic-google-client', 'synthetic-google-nonce')['subject'] ?? null) === 'synthetic-google-subject-token', 'Synthetic signed Google OIDC identity was rejected.');
    $googleHistory = [];
    $googleTransport = socialAuthMockClient([new Response(200, ['Content-Type' => 'application/json'], json_encode([
        'access_token' => 'synthetic-google-access-token', 'token_type' => 'Bearer',
        'expires_in' => 3600, 'id_token' => $validGoogleToken,
    ], JSON_THROW_ON_ERROR))], $googleHistory);
    $resolvedGoogle = (new SocialOAuthClient($validator, $googleTransport))->resolveIdentity(
        'google', 'synthetic-google-authorization-code', str_repeat('v', 43), 'synthetic-google-nonce'
    );
    $googleTokenRequest = $googleHistory[0]['request'] ?? null;
    parse_str(is_object($googleTokenRequest) ? (string) $googleTokenRequest->getBody() : '', $googleTokenBody);
    socialAuthAssert(($resolvedGoogle['subject'] ?? null) === 'synthetic-google-subject-token'
        && ($googleTokenBody['code'] ?? null) === 'synthetic-google-authorization-code'
        && ($googleTokenBody['code_verifier'] ?? null) === str_repeat('v', 43)
        && ($googleTokenBody['redirect_uri'] ?? null) === 'https://social-auth.example.test/account/social/google/callback'
        && count($googleHistory) === 1,
        'Synthetic Google authorization-code exchange did not verify the ID token and exact callback/PKCE values.');
    foreach ([
        'iss' => 'https://attacker.example', 'aud' => 'wrong-client', 'nonce' => 'wrong-nonce',
        'email_verified' => false, 'exp' => $now - 1, 'iat' => $now - 7201,
    ] as $claim => $invalidValue) {
        $invalidClaims = $googleClaims;
        $invalidClaims[$claim] = $invalidValue;
        socialAuthRejects(static fn() => $validator->validate(socialAuthToken($invalidClaims, $rsa), 'synthetic-google-client', 'synthetic-google-nonce'), 'Google');
    }
    socialAuthRejects(static fn() => $validator->validate($validGoogleToken, 'different-client', 'synthetic-google-nonce'), 'Google');

    $facebookClaims = [
        'app_id' => '1234567890', 'is_valid' => true, 'type' => 'USER', 'expires_at' => $now + 3600,
        'data_access_expires_at' => $now + 86400, 'user_id' => '900000000002', 'scopes' => ['public_profile'],
    ];
    FacebookTokenClaims::assertIdentityMatches($facebookClaims, '1234567890', '900000000002', $now);
    socialAuthAssert(!array_key_exists('email', $facebookClaims), 'Facebook test identity should remain valid without email permission.');
    foreach ([
        ['app_id' => '9999999999'], ['is_valid' => false], ['expires_at' => $now - 1],
        ['type' => 'APP'], ['scopes' => []], ['user_id' => ''], ['data_access_expires_at' => $now - 1],
    ] as $replace) {
        socialAuthRejects(static fn() => FacebookTokenClaims::assertValid(array_replace($facebookClaims, $replace), '1234567890', $now), 'Facebook');
    }
    socialAuthRejects(static fn() => FacebookTokenClaims::assertIdentityMatches($facebookClaims, '1234567890', '900000000003', $now), 'Facebook');
    $facebookHistory = [];
    $facebookTransport = socialAuthMockClient([
        new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'access_token' => 'synthetic-facebook-access-token', 'token_type' => 'Bearer', 'expires_in' => 3600,
        ], JSON_THROW_ON_ERROR)),
        new Response(200, ['Content-Type' => 'application/json'], json_encode(['data' => $facebookClaims], JSON_THROW_ON_ERROR)),
        new Response(200, ['Content-Type' => 'application/json'], json_encode(['id' => '900000000002'], JSON_THROW_ON_ERROR)),
    ], $facebookHistory);
    $resolvedFacebook = (new SocialOAuthClient($validator, $facebookTransport))->resolveIdentity(
        'facebook', 'synthetic-facebook-authorization-code', '', ''
    );
    socialAuthAssert(($resolvedFacebook['subject'] ?? null) === '900000000002'
        && count($facebookHistory) === 3
        && str_contains((string) $facebookHistory[1]['request']->getUri(), '/v27.0/debug_token?')
        && str_contains((string) $facebookHistory[1]['request']->getUri(), 'input_token=synthetic-facebook-access-token')
        && str_contains((string) $facebookHistory[2]['request']->getUri(), '/v27.0/me?fields=id')
        && !str_contains((string) $facebookHistory[2]['request']->getUri(), 'email'),
        'Synthetic Facebook code exchange did not validate the app/user token before requesting only the app-scoped ID.');

    $currentCollections = [
        'quiz_attempts' => [], 'exam_drafts' => [], 'weakness_summaries' => [], 'flashcard_reviews' => [],
        'learner_notes' => [], 'question_issue_reports' => [], 'study_calendar' => [],
    ];
    $makePayload = static function (int $version, array $account) use ($currentCollections): array {
        $names = [...array_keys($currentCollections), 'credential_profile'];
        $counts = array_fill_keys(array_keys($currentCollections), 0);
        $counts['credential_profile'] = 1;
        $schemas = array_fill_keys($names, 1);
        $schemas['credential_profile'] = $version;
        return [
            'payload_schema_version' => $version,
            'manifest' => [
                'format' => $version === 1 ? 'boardprep-account-backup-payload-v1' : 'boardprep-account-backup-payload-v2',
                'created_at' => gmdate(DATE_ATOM), 'included_collections' => $names,
                'record_counts' => $counts, 'collection_schema_versions' => $schemas,
            ],
            'account' => $account, 'collections' => $currentCollections,
        ];
    };
    $socialOnlyBackupAccount = [
        'account_id' => 'account-' . str_repeat('a', 32), 'learner_id' => 'account-learner-' . str_repeat('a', 32),
        'username' => 'social-recovery', 'password_hash' => null, 'created_at' => gmdate(DATE_ATOM),
        'updated_at' => gmdate(DATE_ATOM), 'auth_version' => 1, 'status' => 'active', 'preferences' => [],
        'recovery_code_hashes' => [], 'social_identities' => [[
            'provider' => 'facebook', 'subject' => '900000000002', 'linked_at' => gmdate(DATE_ATOM),
        ]],
    ];
    AccountRestoreService::validatePayload($makePayload(2, $socialOnlyBackupAccount));
    $legacyBackupAccount = $socialOnlyBackupAccount;
    unset($legacyBackupAccount['social_identities']);
    $legacyBackupAccount['password_hash'] = password_hash('legacy synthetic backup password', PASSWORD_DEFAULT);
    AccountRestoreService::validatePayload($makePayload(1, $legacyBackupAccount));
    $invalidSocialBackup = $socialOnlyBackupAccount;
    $invalidSocialBackup['social_identities'] = [];
    socialAuthRejects(static fn() => AccountRestoreService::validatePayload($makePayload(2, $invalidSocialBackup)), 'RESTORE_CREDENTIAL_INVALID');

    $signedSecret = 'synthetic-meta-app-secret';
    $signedPayload = ['algorithm' => 'HMAC-SHA256', 'user_id' => '900000000002', 'issued_at' => $now];
    $signedRequest = socialAuthSignedRequest($signedPayload, $signedSecret);
    socialAuthAssert(FacebookSignedRequestValidator::validate($signedRequest, $signedSecret, $now)['user_id'] === '900000000002', 'Valid synthetic Meta signed_request was rejected.');
    socialAuthRejects(static fn() => FacebookSignedRequestValidator::validate($signedRequest, 'wrong-secret', $now), 'signed provider request');
    socialAuthRejects(static fn() => FacebookSignedRequestValidator::validate($signedRequest . 'x', $signedSecret, $now), 'signed provider request');
    socialAuthRejects(static fn() => FacebookSignedRequestValidator::validate(socialAuthSignedRequest(array_replace($signedPayload, ['issued_at' => $now - 86401]), $signedSecret), $signedSecret, $now), 'signed provider request');

    echo "[PASS] Provider configuration is independently disabled by default, incomplete setup fails closed, production account routes remain gated, Google requests use least scopes plus S256 PKCE, and Facebook requests use state plus only public_profile.\n";
    echo "[PASS] Synthetic Google/Facebook registration, returning identity lookup, explicit linking, duplicate prevention, provider disconnect, recovery codes, and last-auth-method protection use the existing account store.\n";
    echo "[PASS] Synthetic Google code exchange, OIDC signature/issuer/audience/expiry/nonce/verified-email checks, Facebook code exchange and app/user/expiry/scope checks, signed-request authenticity, OAuth state expiry, and replay rejection.\n";
    echo "[PASS] Social sign-in rotates the active session, keeps provider subjects out of session identity, and preserves one-time recovery behavior.\n";
    echo "[PASS] Social-only backup schema validates, empty-credential social-only archives fail, and the prior password-only backup schema remains restorable.\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) {
        if ($entry->isDir() && !$entry->isLink()) @rmdir($entry->getPathname());
        else @unlink($entry->getPathname());
    }
    @rmdir($root);
}
