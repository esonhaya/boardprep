<?php

declare(strict_types=1);

foreach ([
    'APP_ENV' => 'testing',
    'APP_DEBUG' => 'false',
    'BOARDPREP_ACCOUNTS_ENABLED' => 'true',
    'APP_ORIGIN' => '',
    'BOARDPREP_GOOGLE_LOGIN_ENABLED' => 'false',
    'BOARDPREP_GOOGLE_CLIENT_ID' => '',
    'BOARDPREP_GOOGLE_CLIENT_SECRET' => '',
    'BOARDPREP_FACEBOOK_LOGIN_ENABLED' => 'false',
    'BOARDPREP_FACEBOOK_APP_ID' => '',
    'BOARDPREP_FACEBOOK_APP_SECRET' => '',
] as $key => $value) {
    putenv($key . '=' . $value);
    $_ENV[$key] = $value;
}

require_once dirname(__DIR__) . '/Doctor/Project/BoardPrep/Simulation/HttpSimulator.php';
require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();

use Tools\Doctor\Project\BoardPrep\Simulation\HttpSimulator;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};
$set = static function (string $key, string $value): void {
    putenv($key . '=' . $value);
    $_ENV[$key] = $value;
};
$http = new HttpSimulator(dirname(__DIR__, 2) . '/public/index.php');
$cookie = ['PHPSESSID' => 'social-http-' . bin2hex(random_bytes(8))];

$login = $http->request('GET', '/account/login', [], [], [], $cookie);
$register = $http->request('GET', '/account/register', [], [], [], $cookie);
$assert($login['status'] === 200 && $register['status'] === 200
    && !str_contains($login['output'], 'Continue with Google')
    && !str_contains($login['output'], 'Continue with Facebook')
    && !str_contains($register['output'], 'Continue with Google')
    && !str_contains($register['output'], 'Continue with Facebook'),
    'Social login controls appeared while both providers were disabled.');

$set('APP_ORIGIN', 'https://boardprep.example.test');
$set('BOARDPREP_GOOGLE_LOGIN_ENABLED', 'true');
$set('BOARDPREP_GOOGLE_CLIENT_ID', 'synthetic-google-client');
$set('BOARDPREP_GOOGLE_CLIENT_SECRET', 'synthetic-google-secret');
$set('BOARDPREP_FACEBOOK_LOGIN_ENABLED', 'true');
$set('BOARDPREP_FACEBOOK_APP_ID', '1234567890');
$set('BOARDPREP_FACEBOOK_APP_SECRET', 'synthetic-facebook-secret');
$login = $http->request('GET', '/account/login', [], [], [], $cookie);
$register = $http->request('GET', '/account/register', [], [], [], $cookie);
$assert($login['status'] === 200 && $register['status'] === 200
    && str_contains($login['output'], 'Continue with Google')
    && str_contains($login['output'], 'Continue with Facebook')
    && str_contains($register['output'], 'Continue with Google')
    && str_contains($register['output'], 'Continue with Facebook'),
    'Fully configured providers were not displayed on login and registration.');

$googleStart = $http->request('GET', '/account/social/google/start', [], [], [], $cookie);
$assert($googleStart['status'] === 302
    && parse_url((string) $googleStart['location'], PHP_URL_HOST) === 'accounts.google.com',
    'Google start did not redirect to the fixed provider authorization host.');
parse_str((string) parse_url((string) $googleStart['location'], PHP_URL_QUERY), $googleQuery);
$googleState = (string) ($googleQuery['state'] ?? '');
$assert(preg_match('/\A[a-f0-9]{64}\z/', $googleState) === 1
    && ($googleQuery['scope'] ?? null) === 'openid email'
    && ($googleQuery['code_challenge_method'] ?? null) === 'S256',
    'Google authorization request did not carry scoped state and PKCE.');
$googleCancel = $http->request('GET', '/account/social/google/callback', [
    'state' => $googleState, 'error' => 'access_denied',
], [], [], $cookie);
$assert($googleCancel['status'] === 303 && $googleCancel['location'] === '/account/login',
    'Google cancellation did not return to login.');
$cancelledPage = $http->request('GET', '/account/login', [], [], [], $cookie);
$assert(str_contains($cancelledPage['output'], 'Sign-in was cancelled'),
    'Google cancellation did not show a readable retry message.');
$googleReplay = $http->request('GET', '/account/social/google/callback', [
    'state' => $googleState, 'error' => 'access_denied',
], [], [], $cookie);
$assert($googleReplay['status'] === 303 && $googleReplay['location'] === '/account/login',
    'Replayed Google callback did not fail closed.');

$facebookStart = $http->request('GET', '/account/social/facebook/start', [], [], [], $cookie);
$assert($facebookStart['status'] === 302
    && parse_url((string) $facebookStart['location'], PHP_URL_HOST) === 'www.facebook.com',
    'Facebook start did not redirect to the fixed provider authorization host.');
parse_str((string) parse_url((string) $facebookStart['location'], PHP_URL_QUERY), $facebookQuery);
$facebookState = (string) ($facebookQuery['state'] ?? '');
$assert(preg_match('/\A[a-f0-9]{64}\z/', $facebookState) === 1
    && ($facebookQuery['scope'] ?? null) === 'public_profile',
    'Facebook authorization requested excess permissions or omitted state.');
$facebookCancel = $http->request('GET', '/account/social/facebook/callback', [
    'state' => $facebookState, 'error' => 'access_denied',
], [], [], $cookie);
$assert($facebookCancel['status'] === 303 && $facebookCancel['location'] === '/account/login',
    'Facebook cancellation did not return to login.');

$set('BOARDPREP_GOOGLE_LOGIN_ENABLED', 'false');
$set('BOARDPREP_FACEBOOK_LOGIN_ENABLED', 'false');
$disabledPage = $http->request('GET', '/account/login', [], [], [], $cookie);
$disabledStart = $http->request('GET', '/account/social/google/start', [], [], [], $cookie);
$assert(!str_contains($disabledPage['output'], 'Continue with Google')
    && !str_contains($disabledPage['output'], 'Continue with Facebook')
    && $disabledStart['status'] === 404,
    'Disabled providers stayed visible or their routes remained usable.');

$set('BOARDPREP_GOOGLE_LOGIN_ENABLED', 'true');
$set('BOARDPREP_GOOGLE_CLIENT_SECRET', '');
$missingConfigPage = $http->request('GET', '/account/register', [], [], [], $cookie);
$missingConfigStart = $http->request('GET', '/account/social/google/start', [], [], [], $cookie);
$assert(!str_contains($missingConfigPage['output'], 'Continue with Google')
    && $missingConfigStart['status'] === 404,
    'A provider with incomplete server configuration was exposed.');

echo "[PASS] Disabled and incomplete providers stay hidden and fail closed; configured provider controls appear on login/registration.\n";
echo "[PASS] Google and Facebook redirect to fixed HTTPS hosts with minimal scopes; cancellation returns safely and a replayed callback is rejected.\n";
