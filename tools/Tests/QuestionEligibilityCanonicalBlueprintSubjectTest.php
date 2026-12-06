<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();
require_once __DIR__ . '/MemoryStorage.php';

putenv('APP_ENV=testing');
putenv('APP_DEBUG=false');
putenv('DB_DRIVER=json');
$_ENV['APP_ENV'] = 'testing';
$_ENV['APP_DEBUG'] = 'false';
$_ENV['DB_DRIVER'] = 'json';
require dirname(__DIR__, 2) . '/bootstrap/app.php';

$storage = new \Tools\Tests\MemoryStorage();
$databaseStorage = new ReflectionProperty(\App\Core\Database::class, 'storage');
$databaseStorage->setValue(\App\Core\App::database(), $storage);

$fixtures = [
    [
        'board' => 'architecture',
        'subject' => 'architecture-utilities-and-construction',
        'domain' => 'architecture-utilities-construction',
        'section' => 'utilities-and-construction',
        'question_id' => 'synthetic-architecture-blueprint-subject',
    ],
    [
        'board' => 'registered-electrical-engineering',
        'subject' => 'registered-electrical-engineering-engineering-sciences-and-allied-subjects',
        'domain' => 'engineering-sciences-and-allied-subjects',
        'section' => 'engineering-sciences-and-allied-subjects',
        'question_id' => 'synthetic-ree-blueprint-subject',
    ],
];

$questions = [];
foreach ($fixtures as $fixture) {
    $questions[] = [
        'id' => $fixture['question_id'],
        'taxonomy' => [
            'board_id' => $fixture['board'],
            'subject_id' => $fixture['subject'],
            'domain_id' => $fixture['domain'],
        ],
    ];
    $storage->create('blueprints', [
        'id' => 'synthetic-' . $fixture['board'],
        'board_id' => $fixture['board'],
        'sections' => [[
            'id' => $fixture['section'],
            'subject_id' => $fixture['subject'],
            'domain_id' => $fixture['domain'],
        ]],
    ]);
    $storage->create('question-eligibility', [
        'id' => 'synthetic-eligibility-' . $fixture['board'],
        'question_ids' => [$fixture['question_id']],
        'exam_ids' => [$fixture['board']],
        'subject_ids' => [$fixture['board'] => $fixture['subject']],
    ]);
}

$index = \App\Services\Question\QuestionEligibilityService::index();
foreach ($fixtures as $fixture) {
    $question = array_values(array_filter(
        $questions,
        static fn(array $candidate): bool => $candidate['id'] === $fixture['question_id']
    ))[0];
    foreach ([null, $index] as $eligibilityIndex) {
        $effective = \App\Services\Question\QuestionEligibilityService::forExam(
            $question,
            $fixture['board'],
            $eligibilityIndex
        );
        if (($effective['subject_id'] ?? '') !== $fixture['subject']) {
            throw new RuntimeException(
                'Blueprint section alias escaped as the effective subject for ' . $fixture['board']
                . '; expected canonical ' . $fixture['subject'] . ', received '
                . (string) ($effective['subject_id'] ?? '(ineligible)')
            );
        }
    }
}

echo "[PASS] Storage-backed and indexed eligibility return configured canonical subject IDs for ARCH and REE blueprint sections.\n";
