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

    $sqliteUnknownRoot = $temporary . '/sqlite-unknown-collection';
    mkdir($sqliteUnknownRoot . '/backup', 0700, true);
    mkdir($sqliteUnknownRoot . '/restore', 0700, true);
    $sqliteUnknownSource = $sqliteUnknownRoot . '/unregistered.json';
    file_put_contents($sqliteUnknownSource, 'unregistered SQLite sidecar');
    $mustReject($sqliteUnknownRoot, 'json/custom.json', $sqliteUnknownSource, 'sqlite');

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
    $previousSqlitePath = $_ENV['DB_SQLITE_PATH'] ?? null;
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
    usleep(100000); // Let the service acquire LOCK_SH before queuing LOCK_EX.

    $writerPid = pcntl_fork();
    if ($writerPid === -1) throw new RuntimeException('Unable to start the isolated competing writer.');
    if ($writerPid === 0) {
        fclose($gateLock);
        $handle = fopen($lockPath, 'c');
        if ($handle === false) exit(2);
        file_put_contents($writerAttempting, 'attempting');
        if (!flock($handle, LOCK_EX)) exit(3);
        // The service releases its lock while unwinding the successful return,
        // just before the caller can publish the marker. Inspect the artifact
        // itself so a scheduler delay cannot misclassify a completed backup.
        $phase = is_file($lockBackup . '/backup-manifest.json')
            && (BackupService::verify($root, $lockBackup)['status'] ?? '') === 'PASS'
            ? 'AFTER_BACKUP'
            : 'DURING_BACKUP';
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

    // SQLite mode also stores blueprints and learner notes in JSON. Verify
    // that they are included, restored to a fresh destination, and protected
    // by the same shared lock for the full snapshot lifetime.
    $sqliteRoot = $temporary . '/sqlite-profile';
    $sqliteStorage = $sqliteRoot . '/storage';
    $sqliteDatabase = $sqliteRoot . '/private/boardprep.sqlite';
    mkdir($sqliteStorage, 0700, true);
    mkdir(dirname($sqliteDatabase), 0700, true);
    $sqlitePdo = new PDO('sqlite:' . $sqliteDatabase, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $sqlitePdo->exec('CREATE TABLE synthetic_attempts (id TEXT PRIMARY KEY, score INTEGER NOT NULL)');
    $sqlitePdo->exec("INSERT INTO synthetic_attempts (id, score) VALUES ('synthetic-attempt-1', 4)");
    $sqlitePdo = null;
    $blueprintsPath = $sqliteStorage . '/blueprints.json';
    $learnerNotesPath = $sqliteStorage . '/learner_notes.json';
    file_put_contents($blueprintsPath, "{\"synthetic\":true}\n");
    file_put_contents($learnerNotesPath, "[{\"id\":\"synthetic-note-1\",\"text\":\"fixture\"}]\n");
    file_put_contents($sqliteStorage . '/attempts.json', "[\"must remain excluded in SQLite mode\"]\n");
    $_ENV['APP_STORAGE_PATH'] = $sqliteStorage;
    $_ENV['DB_DRIVER'] = 'sqlite';
    $_ENV['DB_SQLITE_PATH'] = $sqliteDatabase;
    putenv('APP_STORAGE_PATH=' . $sqliteStorage);
    putenv('DB_DRIVER=sqlite');
    putenv('DB_SQLITE_PATH=' . $sqliteDatabase);

    $sqliteBackup = $sqliteRoot . '/backup';
    $sqliteReport = BackupService::create($root, $sqliteBackup);
    $assert(($sqliteReport['status'] ?? '') === 'PASS', 'SQLite application backup did not pass.');
    $sqliteVerification = BackupService::verify($root, $sqliteBackup);
    $assert(($sqliteVerification['status'] ?? '') === 'PASS', 'SQLite application backup did not verify.');
    $sqliteFiles = [];
    foreach ((array) ($sqliteVerification['manifest']['files'] ?? []) as $entry) {
        if (is_array($entry) && is_string($entry['relative'] ?? null)) $sqliteFiles[$entry['relative']] = $entry;
    }
    $assert(isset($sqliteFiles['sqlite/boardprep.sqlite']), 'SQLite backup omitted the database snapshot.');
    $assert(isset($sqliteFiles['json/blueprints.json'], $sqliteFiles['json/learner_notes.json']), 'SQLite backup omitted JSON-backed mutable state.');
    $assert(!isset($sqliteFiles['json/attempts.json']), 'SQLite backup unexpectedly included a JSON collection owned by SQLite.');
    $assert(($sqliteFiles['json/blueprints.json']['sha256'] ?? null) === hash_file('sha256', $blueprintsPath), 'SQLite backup blueprint hash differs from its source.');
    $assert(($sqliteFiles['json/learner_notes.json']['sha256'] ?? null) === hash_file('sha256', $learnerNotesPath), 'SQLite backup learner-note hash differs from its source.');

    $sqliteRestore = $sqliteRoot . '/restore-fresh';
    $sqliteRestoreReport = BackupService::restore($root, $sqliteBackup, $sqliteRestore);
    $assert(($sqliteRestoreReport['status'] ?? '') === 'PASS', 'SQLite application snapshot did not restore to a fresh destination.');
    $assert(hash_file('sha256', $sqliteRestore . '/blueprints.json') === hash_file('sha256', $blueprintsPath), 'Restored SQLite profile blueprint state differs from the source.');
    $assert(hash_file('sha256', $sqliteRestore . '/learner_notes.json') === hash_file('sha256', $learnerNotesPath), 'Restored SQLite profile learner notes differ from the source.');
    $restoredPdo = new PDO('sqlite:' . $sqliteRestore . '/boardprep.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $integrity = (string) $restoredPdo->query('PRAGMA integrity_check')->fetchColumn();
    $restoredAttempt = $restoredPdo->query("SELECT score FROM synthetic_attempts WHERE id = 'synthetic-attempt-1'")->fetchColumn();
    $assert($integrity === 'ok' && (int) $restoredAttempt === 4, 'Restored SQLite database failed integrity or record checks.');
    $restoredPdo = null;

    $sqliteLock = fopen($sqliteStorage . '/.storage.lock', 'c');
    $assert($sqliteLock !== false && flock($sqliteLock, LOCK_EX | LOCK_NB), 'SQLite shared storage lock was not released after successful backup.');
    flock($sqliteLock, LOCK_UN);
    fclose($sqliteLock);

    // A malformed synthetic SQLite source forces an exception after the
    // shared JSON lock has been acquired; the finally path must release it.
    $badDatabase = $sqliteRoot . '/private/invalid.sqlite';
    file_put_contents($badDatabase, 'synthetic invalid sqlite database');
    $_ENV['DB_SQLITE_PATH'] = $badDatabase;
    putenv('DB_SQLITE_PATH=' . $badDatabase);
    try {
        BackupService::create($root, $sqliteRoot . '/failed-backup');
        throw new RuntimeException('Malformed SQLite database unexpectedly produced a backup.');
    } catch (RuntimeException $exception) {
        $assert(str_contains($exception->getMessage(), 'consistent SQLite backup'), 'Malformed database failed for an unrelated reason.');
    }
    $failureLock = fopen($sqliteStorage . '/.storage.lock', 'c');
    $assert($failureLock !== false && flock($failureLock, LOCK_EX | LOCK_NB), 'SQLite shared storage lock was not released after backup failure.');
    flock($failureLock, LOCK_UN);
    fclose($failureLock);

    // Compete with a writer while the SQLite backup copies a larger JSON
    // sidecar. The shared lock must remain held until verification completes.
    $_ENV['DB_SQLITE_PATH'] = $sqliteDatabase;
    putenv('DB_SQLITE_PATH=' . $sqliteDatabase);
    $notesHandle = fopen($learnerNotesPath, 'wb');
    if ($notesHandle === false) throw new RuntimeException('Unable to create the synthetic SQLite lock fixture.');
    fwrite($notesHandle, '[');
    for ($index = 0; $index < 16; $index++) fwrite($notesHandle, str_repeat(' ', 1024 * 1024));
    fwrite($notesHandle, "]\n");
    fclose($notesHandle);
    $sqliteInitialHash = hash_file('sha256', $learnerNotesPath);
    $sqliteConcurrentBackup = $sqliteRoot . '/concurrent-backup';
    $sqliteLockPath = $sqliteStorage . '/.storage.lock';
    $sqliteGate = fopen($sqliteLockPath, 'c');
    if ($sqliteGate === false || !flock($sqliteGate, LOCK_SH)) throw new RuntimeException('Unable to prepare the isolated SQLite snapshot gate.');
    $sqliteFinished = $sqliteRoot . '/sqlite-backup-finished';
    $sqliteFailed = $sqliteRoot . '/sqlite-backup-failed';
    $sqliteWriterAttempting = $sqliteRoot . '/sqlite-writer-attempting';
    $sqliteWriterAcquired = $sqliteRoot . '/sqlite-writer-acquired';
    $sqliteServicePid = pcntl_fork();
    if ($sqliteServicePid === -1) throw new RuntimeException('Unable to start the isolated SQLite backup process.');
    if ($sqliteServicePid === 0) {
        fclose($sqliteGate);
        try {
            $report = BackupService::create($root, $sqliteConcurrentBackup);
            if (($report['status'] ?? '') !== 'PASS') throw new RuntimeException('SQLite BackupService returned a non-PASS result.');
            file_put_contents($sqliteFinished, 'finished');
            exit(0);
        } catch (Throwable $exception) {
            file_put_contents($sqliteFailed, $exception->getMessage());
            exit(1);
        }
    }
    $sqliteServiceHasLock = false;
    $sqliteLockDeadline = microtime(true) + 10;
    while (microtime(true) < $sqliteLockDeadline && !$sqliteServiceHasLock) {
        foreach (glob('/proc/' . $sqliteServicePid . '/fd/*') ?: [] as $descriptor) {
            if (readlink($descriptor) === $sqliteLockPath) {
                $sqliteServiceHasLock = true;
                break;
            }
        }
        if (!$sqliteServiceHasLock) usleep(1000);
    }
    $assert($sqliteServiceHasLock, 'SQLite BackupService did not open the shared storage lock.');
    usleep(100000); // Let the service acquire LOCK_SH before queuing LOCK_EX.

    $sqliteWriterPid = pcntl_fork();
    if ($sqliteWriterPid === -1) throw new RuntimeException('Unable to start the isolated SQLite sidecar writer.');
    if ($sqliteWriterPid === 0) {
        fclose($sqliteGate);
        $handle = fopen($sqliteLockPath, 'c');
        if ($handle === false) exit(2);
        file_put_contents($sqliteWriterAttempting, 'attempting');
        if (!flock($handle, LOCK_EX)) exit(3);
        $phase = is_file($sqliteConcurrentBackup . '/backup-manifest.json')
            && (BackupService::verify($root, $sqliteConcurrentBackup)['status'] ?? '') === 'PASS'
            ? 'AFTER_BACKUP'
            : 'DURING_BACKUP';
        file_put_contents($sqliteWriterAcquired, $phase);
        if ($phase === 'DURING_BACKUP') file_put_contents($learnerNotesPath, '["concurrent writer"]' . PHP_EOL);
        flock($handle, LOCK_UN);
        fclose($handle);
        exit(0);
    }
    $sqliteAttemptDeadline = microtime(true) + 10;
    while (!is_file($sqliteWriterAttempting) && microtime(true) < $sqliteAttemptDeadline) usleep(1000);
    $assert(is_file($sqliteWriterAttempting), 'SQLite sidecar writer did not begin its lock attempt.');
    flock($sqliteGate, LOCK_UN);
    fclose($sqliteGate);
    $sqliteFinishDeadline = microtime(true) + 20;
    while (!is_file($sqliteFinished) && !is_file($sqliteFailed) && microtime(true) < $sqliteFinishDeadline) usleep(1000);
    $sqliteServiceWait = pcntl_waitpid($sqliteServicePid, $sqliteServiceStatus);
    $sqliteWriterWait = pcntl_waitpid($sqliteWriterPid, $sqliteWriterStatus);
    $assert($sqliteServiceWait === $sqliteServicePid && pcntl_wifexited($sqliteServiceStatus) && pcntl_wexitstatus($sqliteServiceStatus) === 0,
        'Concurrent SQLite backup failed: ' . (is_file($sqliteFailed) ? (string) file_get_contents($sqliteFailed) : 'service timeout or abnormal exit'));
    $assert($sqliteWriterWait === $sqliteWriterPid && pcntl_wifexited($sqliteWriterStatus) && pcntl_wexitstatus($sqliteWriterStatus) === 0, 'Concurrent SQLite sidecar writer failed.');
    $assert((string) file_get_contents($sqliteWriterAcquired) === 'AFTER_BACKUP', 'SQLite JSON sidecar lock was released before backup verification completed.');
    $assert(BackupService::verify($root, $sqliteConcurrentBackup)['status'] === 'PASS', 'Concurrent SQLite application snapshot did not verify.');
    $assert(hash_file('sha256', $sqliteConcurrentBackup . '/json/learner_notes.json') === $sqliteInitialHash, 'Concurrent writer changed the SQLite profile JSON sidecar snapshot.');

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
    if ($previousSqlitePath === null) {
        unset($_ENV['DB_SQLITE_PATH']);
        putenv('DB_SQLITE_PATH');
    } else {
        $_ENV['DB_SQLITE_PATH'] = $previousSqlitePath;
        putenv('DB_SQLITE_PATH=' . $previousSqlitePath);
    }

    echo "[PASS] Backup verification rejects unsafe paths; JSON and SQLite-backed snapshots lock JSON state through copy and verification, and SQLite recovery preserves synthetic database and sidecar state.\n";
} finally {
    if (isset($gateLock) && is_resource($gateLock)) {
        @flock($gateLock, LOCK_UN);
        fclose($gateLock);
    }
    $removeTree($temporary);
}
