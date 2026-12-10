<?php

declare(strict_types=1);

require_once __DIR__ . '/Support/StaticStorageFixture.php';

$root = dirname(__DIR__, 2);
$fixture = StaticStorageFixture::create($root, 'question-audit-duplicate-batch-size');
register_shutdown_function(static function () use ($fixture): void {
    $real = realpath($fixture);
    $tmp = realpath(sys_get_temp_dir());
    if (!is_string($real) || !is_string($tmp)
        || !str_starts_with($real, $tmp . DIRECTORY_SEPARATOR)
        || !str_starts_with(basename($real), 'boardprep-question-audit-duplicate-batch-size-')) return;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $entry) {
        if ($entry->isDir() && !$entry->isLink()) @rmdir($entry->getPathname());
        else @unlink($entry->getPathname());
    }
    @rmdir($real);
});

foreach ([
    'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_TIMEZONE' => 'UTC',
    'DB_DRIVER' => 'json', 'APP_STORAGE_PATH' => $fixture,
    'APP_SESSION_PATH' => $fixture . '/sessions',
] as $key => $value) {
    putenv($key . '=' . $value);
    $_ENV[$key] = $value;
}
@mkdir($fixture . '/sessions', 0700, true);
require_once $root . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();
\App\Core\App::boot();
$storage = new \App\Storage\JsonStorage($fixture);
\App\Core\App::container()->bind(\App\Contracts\StorageInterface::class, static fn() => $storage);

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException('Question audit duplicate batch-size test failed: ' . $message);
};

$questions = [];
$selectedIds = [];
for ($index = 0; $index < 501; $index++) {
    $id = 981000 + $index;
    $token = bin2hex(random_bytes(12));
    $answer = 'answer-' . $token;
    $selectedIds[] = (string) $id;
    $questions[] = [
        'id' => $id,
        'board' => 'let',
        'status' => 'active',
        'source' => 'manual',
        'taxonomy' => ['board_id' => 'let', 'subject_id' => 'english', 'topic_id' => 'synthetic-batch-size'],
        'difficulty' => 'medium',
        'question' => 'Synthetic token-' . $token . ' asks which response applies?',
        'choices' => [$answer, 'distractor-a-' . $token, 'distractor-b-' . $token, 'distractor-c-' . $token],
        'answer' => $answer,
        'explanation' => 'The answer is tied to this synthetic token ' . $token . ' only.',
        'source_ids' => [],
    ];
}
$storage->replace('questions', $questions);

$audit = new \App\Services\Question\QuestionAuditService($storage, $fixture);
$run = $audit->startRun(['source' => 'CANONICAL'], 'question', $selectedIds);
$assert(($run['total'] ?? 0) === 501, 'the selected synthetic scope did not contain 501 canonical records');
$run = $audit->processBatch(1000);
$assert(($run['status'] ?? '') === 'RUNNING'
    && ($run['processed'] ?? 0) === 501
    && ($run['duplicate_processed'] ?? 0) === 0,
    'the structural pass did not checkpoint all 501 selected records before duplicate processing');

$run = $audit->processBatch(1000);
$assert(($run['status'] ?? '') === 'RUNNING'
    && ($run['duplicate_processed'] ?? 0) === \App\Services\Question\QuestionAuditService::DUPLICATE_BATCH_SIZE,
    'the first duplicate checkpoint did not process exactly the configured 500-row bound');
$run = $audit->processBatch(1000);
$assert(($run['status'] ?? '') === 'RUNNING' && ($run['duplicate_processed'] ?? 0) === 501,
    'the final duplicate checkpoint did not process the remaining row');
$run = $audit->processBatch(1000);
$assert(($run['status'] ?? '') === 'COMPLETED'
    && ($run['processed'] ?? 0) === 501
    && ($run['duplicate_processed'] ?? 0) === 501
    && ($run['failed'] ?? 0) === 0,
    'the 501-row run did not reconcile after two bounded duplicate checkpoints');

$items = $storage->all('question-audit-run-items');
$pendingDuplicateItems = array_filter($items, static fn(array $item): bool => ($item['run_id'] ?? '') === ($run['run_id'] ?? '') && ($item['duplicate_status'] ?? '') !== 'DONE');
$assert($pendingDuplicateItems === [], 'the completed run left duplicate checks unprocessed');

echo "[PASS] A 501-record audit uses a bounded 500-row duplicate checkpoint, resumes for the remaining row, and reconciles with no omissions.\n";
