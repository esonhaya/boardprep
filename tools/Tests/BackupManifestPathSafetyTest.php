<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();

use App\Services\Operations\BackupService;

$root = dirname(__DIR__, 2);
$temporary = sys_get_temp_dir() . '/boardprep-backup-path-safety-' . bin2hex(random_bytes(5));

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};
$removeTree = static function (string $directory) use (&$removeTree): void {
    if (!is_dir($directory)) return;
    foreach (new FilesystemIterator($directory) as $entry) {
        if ($entry->isDir() && !$entry->isLink()) $removeTree($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($directory);
};
$writeManifest = static function (string $backup, string $storageMode, string $relative, string $source): void {
    $manifest = [
        'storage_mode' => $storageMode,
        'files' => [[
            'relative' => $relative,
            'bytes' => filesize($source),
            'sha256' => hash_file('sha256', $source),
        ]],
    ];
    file_put_contents($backup . '/backup-manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
};
$mustReject = static function (string $caseRoot, string $relative, string $source, string $storageMode = 'json') use ($root, $assert, $writeManifest): void {
    $backup = $caseRoot . '/backup';
    $destination = $caseRoot . '/restore/nested/target';
    if (!is_dir($backup . '/json/etc')) mkdir($backup . '/json/etc', 0700, true);
    if (!is_dir($destination)) mkdir($destination, 0700, true);
    $writeManifest($backup, $storageMode, $relative, $source);
    $verification = BackupService::verify($root, $backup);
    $assert(($verification['status'] ?? '') === 'FAIL', 'Unsafe manifest path was accepted: ' . $relative);
    try {
        BackupService::restore($root, $backup, $destination);
        throw new RuntimeException('Restore accepted unsafe manifest path: ' . $relative);
    } catch (RuntimeException $exception) {
        $assert(str_contains($exception->getMessage(), 'verification failed'), 'Unsafe restore failed for an unrelated reason.');
    }
    $assert(!is_file($caseRoot . '/restore/outside.txt'), 'Unsafe restore wrote outside its requested destination.');
};

mkdir($temporary, 0700, true);
try {
    // This was reproduced against production code: verify and restore both
    // accepted this manifest and wrote outside the requested restore root.
    $traversalRoot = $temporary . '/traversal';
    mkdir($traversalRoot . '/backup/json', 0700, true);
    mkdir($traversalRoot . '/restore/nested/target', 0700, true);
    $traversalSource = $traversalRoot . '/outside.txt';
    file_put_contents($traversalSource, 'isolated traversal canary');
    $writeManifest($traversalRoot . '/backup', 'json', 'json/../../outside.txt', $traversalSource);
    $verification = BackupService::verify($root, $traversalRoot . '/backup');
    $assert(($verification['status'] ?? '') === 'FAIL', 'Traversal manifest must fail verification.');
    try {
        BackupService::restore($root, $traversalRoot . '/backup', $traversalRoot . '/restore/nested/target');
        throw new RuntimeException('Traversal manifest must not restore.');
    } catch (RuntimeException $exception) {
        $assert(str_contains($exception->getMessage(), 'verification failed'), 'Traversal restore failed for an unrelated reason.');
    }
    $assert(!is_file($traversalRoot . '/restore/outside.txt'), 'Traversal wrote outside the requested restore destination.');

    $absoluteRoot = $temporary . '/absolute';
    mkdir($absoluteRoot . '/backup/etc', 0700, true);
    mkdir($absoluteRoot . '/restore/nested/target', 0700, true);
    $absoluteSource = $absoluteRoot . '/backup/etc/passwd';
    file_put_contents($absoluteSource, 'isolated absolute-path canary');
    $mustReject($absoluteRoot, '/etc/passwd', $absoluteSource);

    $unknownRoot = $temporary . '/unknown-collection';
    mkdir($unknownRoot . '/backup/json', 0700, true);
    mkdir($unknownRoot . '/restore/nested/target', 0700, true);
    $unknownSource = $unknownRoot . '/backup/json/custom.json';
    file_put_contents($unknownSource, 'unregistered collection');
    $mustReject($unknownRoot, 'json/custom.json', $unknownSource);

    $modeRoot = $temporary . '/wrong-mode';
    mkdir($modeRoot . '/backup/sqlite', 0700, true);
    mkdir($modeRoot . '/restore/nested/target', 0700, true);
    $modeSource = $modeRoot . '/backup/sqlite/boardprep.sqlite';
    file_put_contents($modeSource, 'sqlite-mode marker');
    $mustReject($modeRoot, 'sqlite/boardprep.sqlite', $modeSource, 'json');

    $symlinkRoot = $temporary . '/symlink';
    mkdir($symlinkRoot . '/backup/json', 0700, true);
    mkdir($symlinkRoot . '/restore/nested/target', 0700, true);
    $symlinkSource = $symlinkRoot . '/private-source.txt';
    file_put_contents($symlinkSource, 'private source must not be imported');
    if (!@symlink($symlinkSource, $symlinkRoot . '/backup/json/attempts.json')) {
        throw new RuntimeException('Unable to create symlink fixture required by this safety test.');
    }
    $writeManifest($symlinkRoot . '/backup', 'json', 'json/attempts.json', $symlinkSource);
    $symlinkVerification = BackupService::verify($root, $symlinkRoot . '/backup');
    $assert(($symlinkVerification['status'] ?? '') === 'FAIL', 'Backup file symlink must fail verification.');
    try {
        BackupService::restore($root, $symlinkRoot . '/backup', $symlinkRoot . '/restore/nested/target');
        throw new RuntimeException('Restore accepted symlinked backup content.');
    } catch (RuntimeException $exception) {
        $assert(str_contains($exception->getMessage(), 'verification failed'), 'Symlink restore failed for an unrelated reason.');
    }

    $validRoot = $temporary . '/valid';
    mkdir($validRoot . '/backup/json', 0700, true);
    $validSource = $validRoot . '/backup/json/attempts.json';
    file_put_contents($validSource, "[]\n");
    $writeManifest($validRoot . '/backup', 'json', 'json/attempts.json', $validSource);
    $validVerification = BackupService::verify($root, $validRoot . '/backup');
    $assert(($validVerification['status'] ?? '') === 'PASS', 'A supported mutable collection backup must verify.');
    $validRestore = BackupService::restore($root, $validRoot . '/backup', $validRoot . '/restore');
    $assert(($validRestore['status'] ?? '') === 'PASS', 'A supported mutable collection backup must restore.');
    $assert(file_get_contents($validRoot . '/restore/attempts.json') === "[]\n", 'Valid restore content changed.');

    $duplicateRoot = $temporary . '/duplicate-entry';
    mkdir($duplicateRoot . '/backup/json', 0700, true);
    $duplicateSource = $duplicateRoot . '/backup/json/attempts.json';
    file_put_contents($duplicateSource, "[]\n");
    $writeManifest($duplicateRoot . '/backup', 'json', 'json/attempts.json', $duplicateSource);
    $duplicateManifest = json_decode((string) file_get_contents($duplicateRoot . '/backup/backup-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
    $duplicateManifest['files'][] = $duplicateManifest['files'][0];
    file_put_contents($duplicateRoot . '/backup/backup-manifest.json', json_encode($duplicateManifest, JSON_THROW_ON_ERROR));
    $assert(BackupService::verify($root, $duplicateRoot . '/backup')['status'] === 'FAIL', 'Duplicate manifest entries must fail verification.');

    $symlinkTargetRoot = $temporary . '/symlink-target';
    mkdir($symlinkTargetRoot . '/backup/json', 0700, true);
    mkdir($symlinkTargetRoot . '/restore', 0700, true);
    $targetSource = $symlinkTargetRoot . '/backup/json/attempts.json';
    $outsideTarget = $symlinkTargetRoot . '/outside-target.json';
    file_put_contents($targetSource, "[\"restored\"]\n");
    file_put_contents($outsideTarget, "[\"preserved\"]\n");
    $writeManifest($symlinkTargetRoot . '/backup', 'json', 'json/attempts.json', $targetSource);
    if (!@symlink($outsideTarget, $symlinkTargetRoot . '/restore/attempts.json')) {
        throw new RuntimeException('Unable to create restore-target symlink fixture required by this safety test.');
    }
    try {
        BackupService::restore($root, $symlinkTargetRoot . '/backup', $symlinkTargetRoot . '/restore', false, true);
        throw new RuntimeException('Restore must not follow a symlinked destination file.');
    } catch (RuntimeException $exception) {
        $assert(str_contains($exception->getMessage(), 'Symlinked backup or restore paths'), 'Symlink target restore failed for an unrelated reason.');
    }
    $assert(file_get_contents($outsideTarget) === "[\"preserved\"]\n", 'Restore changed a file outside its requested destination through a symlink.');

    if (!function_exists('pcntl_fork') || !is_dir('/proc/self/fd')) {
        throw new RuntimeException('JSON backup lock-lifetime regression requires pcntl and procfs.');
    }

    // Keep a synthetic JSON collection large enough to observe the snapshot
    // window. A competing writer must remain blocked until the backup and its
    // manifest verification both finish.
    $lockRoot = $temporary . '/json-lock-lifetime';
    $lockStorage = $lockRoot . '/storage';
    $lockBackup = $lockRoot . '/backup';
    mkdir($lockStorage, 0700, true);
    $attemptsPath = $lockStorage . '/attempts.json';
    $attempts = fopen($attemptsPath, 'wb');
    if ($attempts === false) throw new RuntimeException('Unable to create the synthetic JSON backup fixture.');
    fwrite($attempts, '[');
    for ($index = 0; $index < 32; $index++) fwrite($attempts, str_repeat(' ', 1024 * 1024));
    fwrite($attempts, "]\n");
    fclose($attempts);
    $initialHash = hash_file('sha256', $attemptsPath);

    $previousStorage = $_ENV['APP_STORAGE_PATH'] ?? null;
    $previousDriver = $_ENV['DB_DRIVER'] ?? null;
    $_ENV['APP_STORAGE_PATH'] = $lockStorage;
    $_ENV['DB_DRIVER'] = 'json';
    putenv('APP_STORAGE_PATH=' . $lockStorage);
    putenv('DB_DRIVER=json');

    $lockPath = $lockStorage . '/.storage.lock';
    $gateLock = fopen($lockPath, 'c');
    if ($gateLock === false || !flock($gateLock, LOCK_SH)) throw new RuntimeException('Unable to prepare the isolated JSON snapshot gate.');

    $backupFinished = $lockRoot . '/backup-finished';
    $backupFailed = $lockRoot . '/backup-failed';
    $writerAttempting = $lockRoot . '/writer-attempting';
    $writerAcquired = $lockRoot . '/writer-acquired';
    $servicePid = pcntl_fork();
    if ($servicePid === -1) throw new RuntimeException('Unable to start the isolated JSON backup process.');
    if ($servicePid === 0) {
        fclose($gateLock);
        try {
            $report = BackupService::create($root, $lockBackup);
            if (($report['status'] ?? '') !== 'PASS') throw new RuntimeException('BackupService returned a non-PASS result.');
            file_put_contents($backupFinished, 'finished');
            exit(0);
        } catch (Throwable $exception) {
            file_put_contents($backupFailed, $exception->getMessage());
            exit(1);
        }
    }

    $serviceHasLock = false;
    $lockDeadline = microtime(true) + 10;
    while (microtime(true) < $lockDeadline && !$serviceHasLock) {
        foreach (glob('/proc/' . $servicePid . '/fd/*') ?: [] as $descriptor) {
            if (readlink($descriptor) === $lockPath) {
                $serviceHasLock = true;
                break;
            }
        }
        if (!$serviceHasLock) usleep(1000);
    }
    $assert($serviceHasLock, 'BackupService did not open the isolated storage lock.');

    $writerPid = pcntl_fork();
    if ($writerPid === -1) throw new RuntimeException('Unable to start the isolated competing writer.');
    if ($writerPid === 0) {
        fclose($gateLock);
        $handle = fopen($lockPath, 'c');
        if ($handle === false) exit(2);
        file_put_contents($writerAttempting, 'attempting');
        if (!flock($handle, LOCK_EX)) exit(3);
        // Give a completing service process time to publish its return marker.
        // If the lock was released after hashing but before copying, this
        // writer enters during the large copy and invalidates the manifest.
        usleep(25000);
        $phase = is_file($backupFinished) ? 'AFTER_BACKUP' : 'DURING_BACKUP';
        file_put_contents($writerAcquired, $phase);
        if ($phase === 'DURING_BACKUP') file_put_contents($attemptsPath, "[\"concurrent writer\"]\n");
        flock($handle, LOCK_UN);
        fclose($handle);
        exit(0);
    }

    $attemptDeadline = microtime(true) + 10;
    while (!is_file($writerAttempting) && microtime(true) < $attemptDeadline) usleep(1000);
    $assert(is_file($writerAttempting), 'Competing writer did not begin its lock attempt.');
    flock($gateLock, LOCK_UN);
    fclose($gateLock);

    $finishDeadline = microtime(true) + 20;
    while (!is_file($backupFinished) && !is_file($backupFailed) && microtime(true) < $finishDeadline) usleep(1000);
    $serviceWait = pcntl_waitpid($servicePid, $serviceStatus);
    $writerWait = pcntl_waitpid($writerPid, $writerStatus);
    $assert($serviceWait === $servicePid && pcntl_wifexited($serviceStatus) && pcntl_wexitstatus($serviceStatus) === 0,
        'Concurrent JSON backup failed: ' . (is_file($backupFailed) ? (string) file_get_contents($backupFailed) : 'service timeout or abnormal exit'));
    $assert($writerWait === $writerPid && pcntl_wifexited($writerStatus) && pcntl_wexitstatus($writerStatus) === 0, 'Concurrent JSON writer failed.');
    $assert((string) file_get_contents($writerAcquired) === 'AFTER_BACKUP', 'JSON mutation lock was released before the consistent backup and verification completed.');
    $assert(BackupService::verify($root, $lockBackup)['status'] === 'PASS', 'Concurrent JSON backup did not verify.');
    $assert(hash_file('sha256', $lockBackup . '/json/attempts.json') === $initialHash, 'Concurrent writer changed the synthetic backup snapshot.');

    if ($previousStorage === null) {
        unset($_ENV['APP_STORAGE_PATH']);
        putenv('APP_STORAGE_PATH');
    } else {
        $_ENV['APP_STORAGE_PATH'] = $previousStorage;
        putenv('APP_STORAGE_PATH=' . $previousStorage);
    }
    if ($previousDriver === null) {
        unset($_ENV['DB_DRIVER']);
        putenv('DB_DRIVER');
    } else {
        $_ENV['DB_DRIVER'] = $previousDriver;
        putenv('DB_DRIVER=' . $previousDriver);
    }

    echo "[PASS] Backup verification rejects unsafe paths; JSON snapshot locking blocks concurrent writes through copy and integrity verification.\n";
} finally {
    if (isset($gateLock) && is_resource($gateLock)) {
        @flock($gateLock, LOCK_UN);
        fclose($gateLock);
    }
    $removeTree($temporary);
}
