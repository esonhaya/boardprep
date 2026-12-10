<?php

declare(strict_types=1);

require_once __DIR__ . '/Support/StaticStorageFixture.php';

$root = dirname(__DIR__, 2);
$fixture = StaticStorageFixture::create($root, 'question-audit-duplicate-id');
register_shutdown_function(static function () use ($fixture): void {
    $real = realpath($fixture);
    $tmp = realpath(sys_get_temp_dir());
    if (!is_string($real) || !is_string($tmp) || !str_starts_with($real, $tmp . DIRECTORY_SEPARATOR)
        || !str_starts_with(basename($real), 'boardprep-question-audit-duplicate-id-')) return;
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) {
        if ($entry->isDir() && !$entry->isLink()) @rmdir($entry->getPathname());
        else @unlink($entry->getPathname());
    }
    @rmdir($real);
});
foreach ([
    'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_TIMEZONE' => 'UTC',
    'DB_DRIVER' => 'json', 'APP_STORAGE_PATH' => $fixture,
] as $key => $value) { putenv($key . '=' . $value); $_ENV[$key] = $value; }
require_once $root . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();
\App\Core\App::boot();

$question = [
    'id' => 88001, 'board' => 'let', 'status' => 'active', 'difficulty' => 'medium',
    'taxonomy' => ['board_id' => 'let', 'subject_id' => 'english', 'topic_id' => 'english-inference'],
    'question' => 'Which conclusion is supported by the recorded evidence?',
    'choices' => [
        ['id' => 'A', 'text' => 'The recorded observation supports the stated conclusion.'],
        ['id' => 'B', 'text' => 'The observation proves an unrelated cause.'],
        ['id' => 'C', 'text' => 'No observation can support a limited conclusion.'],
        ['id' => 'D', 'text' => 'The conclusion is broader than the recorded evidence.'],
    ],
    'answer' => 'A',
    'explanation' => 'The conclusion follows only from the observation described in the item.',
    'source_ids' => [],
];
$duplicateQuestions = [$question, $question];
$inner = new \App\Storage\JsonStorage($fixture);
$inner->replace('questions', [$question]);
$storage = new class($fixture, $duplicateQuestions) extends \App\Storage\JsonStorage {
    public function __construct(string $path, private array $duplicateQuestions)
    {
        parent::__construct($path);
    }

    public function all(string $collection): array
    {
        return $collection === 'questions' ? $this->duplicateQuestions : parent::all($collection);
    }

    public function where(string $collection, array $criteria): array
    {
        if ($collection !== 'questions') return parent::where($collection, $criteria);
        return array_values(array_filter($this->duplicateQuestions, static function (array $record) use ($criteria): bool {
            foreach ($criteria as $field => $value) {
                $current = $record[$field] ?? null;
                $matches = $field === 'id' && is_scalar($current) && is_scalar($value)
                    ? (string) $current === (string) $value
                    : $current === $value;
                if (!$matches) return false;
            }
            return true;
        }));
    }
};
\App\Core\App::container()->bind(\App\Contracts\StorageInterface::class, static fn() => $storage);

$audit = new \App\Services\Question\QuestionAuditService($storage, $fixture);
$keys = ['CANONICAL:88001#DUPLICATE:1', 'CANONICAL:88001#DUPLICATE:2'];
$run = $audit->startRun(['question_id' => '88001'], 'question', $keys);
if ($run['total'] !== 2) throw new RuntimeException('A duplicate-ID scoped run did not include both distinct source records.');
while ($run['status'] === 'RUNNING') $run = $audit->processBatch(250);
if ($run['status'] !== 'COMPLETED' || $run['processed'] !== 2 || $run['failed'] !== 0) {
    throw new RuntimeException('Duplicate-ID records did not complete as a reconciled audit run.');
}
$records = array_values(array_filter($storage->all('question-audit-records'), static fn(array $record): bool => str_starts_with((string) ($record['question_key'] ?? ''), 'CANONICAL:88001#DUPLICATE:')));
$duplicateFindings = array_values(array_filter($storage->all('question-audit-findings'), static fn(array $finding): bool => ($finding['question_id'] ?? '') === '88001' && ($finding['code'] ?? '') === 'DUPLICATE_QUESTION_ID'));
if (count($records) !== 2 || count(array_unique(array_column($records, 'id'))) !== 2 || count($duplicateFindings) !== 2) {
    throw new RuntimeException('Each duplicate source record did not receive its own stable audit record and confirmed defect.');
}
$detail = $audit->questionDetail('88001', 'CANONICAL', $keys[1]);
if (!is_array($detail) || ($detail['question_key'] ?? '') !== $keys[1] || ($detail['duplicate_id_count'] ?? 0) !== 2) {
    throw new RuntimeException('The detail workspace could not address one duplicated question ID precisely.');
}
try {
    $audit->createCorrectionProposal('88001', 'local-developer', []);
    throw new RuntimeException('A correction proposal was allowed to target a duplicated canonical question ID.');
} catch (RuntimeException $exception) {
    if ($exception->getMessage() !== 'DUPLICATE_CANONICAL_ID_REQUIRES_TECHNICAL_REPAIR') throw $exception;
}

echo "[PASS] Duplicate IDs remain separate audit records, findings, rerun selections, and question-detail targets.\n";
