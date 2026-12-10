<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();

$root = sys_get_temp_dir() . '/boardprep-storage-cache-' . bin2hex(random_bytes(6));
if (!mkdir($root, 0700, true) && !is_dir($root)) throw new RuntimeException('Unable to create cache test directory.');
foreach (['APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_TIMEZONE' => 'UTC', 'DB_DRIVER' => 'json', 'APP_STORAGE_PATH' => $root . '/cache-storage'] as $key => $value) {
    putenv($key . '=' . $value);
    $_ENV[$key] = $value;
}
\App\Core\App::boot();
$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException('Storage read-cache test failed: ' . $message);
};
$cleanup = static function () use ($root): void {
    if (!is_dir($root)) return;
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) {
        if ($entry->isDir() && !$entry->isLink()) @rmdir($entry->getPathname());
        else @unlink($entry->getPathname());
    }
    @rmdir($root);
};
register_shutdown_function($cleanup);

$json = new \App\Storage\JsonStorage($root . '/json');
$json->replace('questions', [['id' => '1', 'value' => 'initial']]);
$assert($json->all('questions')[0]['value'] === 'initial', 'JSON initial read failed.');
$json->update('questions', '1', ['value' => 'updated']);
$assert($json->all('questions')[0]['value'] === 'updated', 'JSON cache was not invalidated after update.');
$json->create('questions', ['id' => '2', 'value' => 'created']);
$assert(count($json->all('questions')) === 2, 'JSON cache was not invalidated after create.');
$externalPath = $root . '/json/questions.json';
$externalTemp = $externalPath . '.external';
file_put_contents($externalTemp, json_encode([['id' => '1', 'value' => 'external']], JSON_THROW_ON_ERROR));
rename($externalTemp, $externalPath);
$assert($json->all('questions') === [['id' => '1', 'value' => 'external']], 'JSON cache missed an atomic external collection replacement.');

$largeFindingRows = [];
for ($index = 0; $index < 1500; $index++) {
    $largeFindingRows[] = [
        'id' => 'finding-' . $index,
        'question_key' => $index === 1499 ? 'CANONICAL:cold-cache' : 'CANONICAL:' . $index,
        'audit_record_id' => 'qar-' . $index,
        'duplicate_group' => $index === 1499 ? 'duplicate-cold-cache' : 'duplicate-' . ($index % 80),
        'payload' => str_repeat('x', 900),
    ];
}
$json->replace('question-audit-findings', $largeFindingRows);
$coldJson = new \App\Storage\JsonStorage($root . '/json');
$coldMatches = $coldJson->where('question-audit-findings', ['question_key' => 'CANONICAL:cold-cache']);
$assert(count($coldMatches) === 1 && $coldMatches[0]['id'] === 'finding-1499', 'Large audit finding query failed on a cold index cache.');
$coldGroup = $coldJson->where('question-audit-findings', ['duplicate_group' => 'duplicate-cold-cache']);
$assert(count($coldGroup) === 1 && $coldGroup[0]['question_key'] === 'CANONICAL:cold-cache', 'Large duplicate-group query failed on a cold index cache.');
$recordFindings = $coldJson->findManyByField('question-audit-findings', 'audit_record_id', ['qar-1499']);
$assert(($recordFindings['qar-1499'][0]['id'] ?? '') === 'finding-1499', 'Indexed audit-record finding lookup failed.');
$coldJson->upsertMany('question-audit-findings', [
    ['id' => 'finding-1499', 'question_key' => 'CANONICAL:cold-cache', 'audit_record_id' => 'qar-1499', 'duplicate_group' => 'duplicate-cold-cache', 'updated' => true],
    ['id' => 'finding-new', 'question_key' => 'CANONICAL:new', 'audit_record_id' => 'qar-new', 'duplicate_group' => '', 'updated' => true],
]);
$afterStreamUpsert = new \App\Storage\JsonStorage($root . '/json');
$assert(count($afterStreamUpsert->all('question-audit-findings')) === 1501, 'Streaming upsert did not preserve unrelated audit findings and append the new one.');
$assert(($afterStreamUpsert->find('question-audit-findings', 'finding-1499')['updated'] ?? false) === true, 'Streaming upsert did not replace the targeted audit finding.');
$assert(($afterStreamUpsert->findManyByField('question-audit-findings', 'audit_record_id', ['qar-new'])['qar-new'][0]['id'] ?? '') === 'finding-new', 'Streaming upsert did not refresh the audit-record index.');

$largeQuestions = [];
for ($index = 0; $index < 1400; $index++) {
    $largeQuestions[] = ['id' => 'question-' . $index, 'question' => str_repeat('x', 900), 'ordinal' => $index];
}
$json->replace('questions', $largeQuestions);
$coldQuestionIndexPath = $root . '/json/.boardprep-cache/json-index-' . hash('sha256', 'questions') . '.json';
@unlink($coldQuestionIndexPath);
$indexedJson = new \App\Storage\JsonStorage($root . '/json');
$questionMatches = $indexedJson->findManyById('questions', ['question-1399', 'question-2']);
$assert(($questionMatches['question-1399'][0]['ordinal'] ?? null) === 1399, 'Writer-built question index did not return the requested row.');
$assert(($questionMatches['question-2'][0]['ordinal'] ?? null) === 2, 'Writer-built question index did not return multiple requested rows.');
$assert(is_file($coldQuestionIndexPath), 'JSON bounded lookup did not create a missing private sidecar index.');
$assert($indexedJson->where('questions', ['id' => 'question-1399'])[0]['ordinal'] === 1399, 'Indexed single-question lookup failed.');
$indexMetrics = $indexedJson->operationMetrics();
$assert(($indexMetrics['reads'] ?? -1) === 0, 'Indexed question lookup decoded the whole question collection.');
$assert(($indexMetrics['index_builds'] ?? 0) === 1 && ($indexMetrics['indexed_record_reads'] ?? 0) === 2, 'Question lookup did not report its lazy index build and bounded record reads.');

$snapshotSource = $root . '/snapshot-source.txt';
file_put_contents($snapshotSource, 'source-v1');
\App\Services\Shared\RepositorySnapshotCache::store('snapshot-cache-test', [$snapshotSource], 'v1', ['value' => 'cached-v1']);
$snapshot = \App\Services\Shared\RepositorySnapshotCache::load('snapshot-cache-test', [$snapshotSource], 'v1');
$assert(($snapshot['value'] ?? '') === 'cached-v1', 'Source-signature cache did not return a matching snapshot.');
$snapshotTemp = $snapshotSource . '.new';
file_put_contents($snapshotTemp, 'source-v2');
rename($snapshotTemp, $snapshotSource);
$assert(\App\Services\Shared\RepositorySnapshotCache::load('snapshot-cache-test', [$snapshotSource], 'v1') === null, 'Source-signature cache did not invalidate after an atomic source update.');
$snapshotCachePath = $root . '/cache-storage/.boardprep-cache/snapshot-cache-test.json';
$assert((fileperms($snapshotCachePath) & 0777) === 0600, 'Snapshot cache file permissions are not private.');

if (extension_loaded('pdo_sqlite')) {
    $databasePath = $root . '/cache.sqlite';
    $pdo = new PDO('sqlite:' . $databasePath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE TABLE storage_records (collection TEXT NOT NULL, record_id TEXT NOT NULL, payload TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, PRIMARY KEY(collection, record_id))');
    $sqlite = new \App\Storage\SqliteStorage($pdo);
    $sqlite->create('audit', ['id' => '1', 'value' => 'initial']);
    $assert($sqlite->all('audit')[0]['value'] === 'initial', 'SQLite initial read failed.');
    $sqlite->update('audit', '1', ['value' => 'updated']);
    $assert($sqlite->all('audit')[0]['value'] === 'updated', 'SQLite cache was not invalidated after update.');
    $other = new PDO('sqlite:' . $databasePath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $other->exec("UPDATE storage_records SET payload = '{\"id\":\"1\",\"value\":\"external\"}' WHERE collection = 'audit' AND record_id = '1'");
    $assert($sqlite->all('audit')[0]['value'] === 'external', 'SQLite cache missed a write from another connection.');
    $sqlite->replace('audit', [['id' => '2', 'value' => 'replacement']]);
    $assert($sqlite->all('audit') === [['id' => '2', 'value' => 'replacement']], 'SQLite cache was not invalidated after replace.');
    $sqlite->replace('questions', [['id' => 'q-1', 'value' => 'one'], ['id' => 'q-2', 'value' => 'two']]);
    $sqliteMatches = $sqlite->findManyById('questions', ['q-2']);
    $assert(($sqliteMatches['q-2'][0]['value'] ?? '') === 'two', 'SQLite indexed multi-record lookup failed.');
    $sqlite->replace('question-audit-findings', [['id' => 'f-1', 'audit_record_id' => 'qar-1', 'question_key' => 'CANONICAL:1']]);
    $sqliteRecordMatches = $sqlite->findManyByField('question-audit-findings', 'audit_record_id', ['qar-1']);
    $assert(($sqliteRecordMatches['qar-1'][0]['id'] ?? '') === 'f-1', 'SQLite audit-record field lookup failed.');
    $sqlite->upsertMany('question-audit-findings', [
        ['id' => 'f-1', 'audit_record_id' => 'qar-1', 'question_key' => 'CANONICAL:1', 'updated' => true],
        ['id' => 'f-2', 'audit_record_id' => 'qar-2', 'question_key' => 'CANONICAL:2'],
    ]);
    $assert(count($sqlite->all('question-audit-findings')) === 2 && ($sqlite->find('question-audit-findings', 'f-1')['updated'] ?? false) === true, 'SQLite transactional upsert failed to preserve and update rows.');
    $assert(($sqlite->operationMetrics()['transactions'] ?? 0) >= 2, 'SQLite transaction timing metrics were not recorded.');
} else {
    echo "SQLITE_CACHE_TEST=SKIPPED_PDO_SQLITE_UNAVAILABLE\n";
}

$cleanup();
echo "STORAGE_READ_CACHE_TEST=PASS\n";
