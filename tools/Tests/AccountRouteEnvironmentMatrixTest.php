<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);

if (($argv[1] ?? '') === '--route-capture') {
    require_once $root . '/app/Core/Autoloader.php';
    \App\Core\Autoloader::register();
    \App\Core\App::boot();
    $router = new class {
        /** @var list<array{method:string,path:string}> */
        public array $routes = [];

        public function get(string $path, mixed $handler): void
        {
            $this->routes[] = ['method' => 'GET', 'path' => $path];
        }

        public function post(string $path, mixed $handler): void
        {
            $this->routes[] = ['method' => 'POST', 'path' => $path];
        }
    };
    require $root . '/routes/web.php';
    echo json_encode($router->routes, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit(0);
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};

$expectedFeatures = [
    'GET /account',
    'GET /account/register', 'POST /account/register',
    'GET /account/login', 'POST /account/login', 'POST /account/logout',
    'GET /account/profile', 'GET /account/security',
    'POST /account/password', 'POST /account/recovery-codes',
    'GET /account/recover', 'POST /account/recover',
    'POST /account/export', 'POST /account/deletion-request',
    'GET /account/social/google/start', 'GET /account/social/facebook/start',
    'GET /account/social/google/callback', 'GET /account/social/facebook/callback',
    'POST /account/social/google/link', 'POST /account/social/facebook/link',
    'POST /account/social/google/enroll-password', 'POST /account/social/facebook/enroll-password',
    'POST /account/social/google/confirm-delete', 'POST /account/social/facebook/confirm-delete',
    'POST /account/social/google/confirm-export', 'POST /account/social/facebook/confirm-export',
    'POST /account/social/google/confirm-unlink', 'POST /account/social/facebook/confirm-unlink',
    'POST /account/social/google/confirm-recovery', 'POST /account/social/facebook/confirm-recovery',
    'POST /account/social/unlink', 'POST /account/password/enroll',
];
$expectedCompliance = [
    'POST /account/social/facebook/deauthorize',
    'POST /account/social/facebook/data-deletion',
];
$expectedAll = array_merge($expectedFeatures, $expectedCompliance);
sort($expectedFeatures, SORT_STRING);
sort($expectedCompliance, SORT_STRING);
sort($expectedAll, SORT_STRING);

$storageRoot = sys_get_temp_dir() . '/boardprep-b777-route-matrix-' . bin2hex(random_bytes(8));
$setEnvironment = static function (array $values): array {
    $previous = [];
    foreach ($values as $key => $value) {
        $previous[$key] = getenv($key);
        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
    }
    return $previous;
};
$restoreEnvironment = static function (array $previous): void {
    foreach ($previous as $key => $value) {
        if ($value === false) {
            putenv($key);
            unset($_ENV[$key]);
        } else {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
};
$capture = static function () use ($root): array {
    $process = proc_open(
        [PHP_BINARY, __FILE__, '--route-capture'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $root
    );
    if (!is_resource($process)) throw new RuntimeException('Could not start isolated route registration probe.');
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    if ($exitCode !== 0) throw new RuntimeException('Route registration probe failed: ' . trim((string) $stderr));
    $routes = json_decode((string) $stdout, true);
    if (!is_array($routes)) throw new RuntimeException('Route registration probe returned invalid JSON.');
    return $routes;
};
$removeOwnedTree = static function (string $path) use (&$removeOwnedTree): void {
    if (!is_dir($path)) {
        if (is_file($path) || is_link($path)) unlink($path);
        return;
    }
    foreach (new DirectoryIterator($path) as $entry) {
        if ($entry->isDot()) continue;
        $removeOwnedTree($entry->getPathname());
    }
    rmdir($path);
};

$scenarios = [
    ['production_flags_off', 'production', 'false', 'false', 'false', false],
    ['production_flags_on', 'production', 'true', 'true', 'true', false],
    ['nonproduction_accounts_off', 'testing', 'false', 'true', 'true', false],
    ['nonproduction_accounts_on', 'testing', 'true', 'false', 'false', true],
];

try {
    foreach ($scenarios as [$name, $environment, $accounts, $google, $facebook, $featuresEnabled]) {
        $previous = $setEnvironment([
            'APP_ENV' => $environment,
            'APP_DEBUG' => 'false',
            'APP_TIMEZONE' => 'UTC',
            'DB_DRIVER' => 'json',
            'APP_STORAGE_PATH' => $storageRoot . '/' . $name,
            'BOARDPREP_ACCOUNTS_ENABLED' => $accounts,
            'APP_ORIGIN' => 'https://boardprep-route-matrix.example.test',
            'BOARDPREP_GOOGLE_LOGIN_ENABLED' => $google,
            'BOARDPREP_GOOGLE_CLIENT_ID' => 'synthetic-google-client',
            'BOARDPREP_GOOGLE_CLIENT_SECRET' => 'synthetic-google-secret',
            'BOARDPREP_FACEBOOK_LOGIN_ENABLED' => $facebook,
            'BOARDPREP_FACEBOOK_APP_ID' => '1234567890',
            'BOARDPREP_FACEBOOK_APP_SECRET' => 'synthetic-facebook-secret',
        ]);
        try {
            $routes = $capture();
        } finally {
            $restoreEnvironment($previous);
        }

        $accountKeys = [];
        foreach ($routes as $route) {
            if (!is_array($route)) continue;
            $key = (string) ($route['method'] ?? '') . ' ' . (string) ($route['path'] ?? '');
            if (str_starts_with((string) ($route['path'] ?? ''), '/account')) $accountKeys[] = $key;
        }
        $sortedAccountKeys = $accountKeys;
        sort($sortedAccountKeys, SORT_STRING);
        $expected = $featuresEnabled ? $expectedAll : $expectedCompliance;
        $assert(count($accountKeys) === count(array_unique($accountKeys))
            && $sortedAccountKeys === $expected,
            $name . ' registered an unexpected account/social route set: ' . implode(', ', $sortedAccountKeys));
    }
} finally {
    $removeOwnedTree($storageRoot);
}

echo "[PASS] All 32 account and social feature routes register only behind the nonproduction account gate; both signed Facebook compliance endpoints remain the only production exception across four flag/environment combinations.\n";
