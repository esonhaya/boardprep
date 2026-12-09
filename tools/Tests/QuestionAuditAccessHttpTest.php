<?php

declare(strict_types=1);

putenv('APP_ENV=testing');
putenv('APP_DEBUG=false');
putenv('BOARDPREP_ACCOUNTS_ENABLED=false');

require_once dirname(__DIR__) . '/Doctor/Project/BoardPrep/Simulation/HttpSimulator.php';
require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();

use Tools\Doctor\Project\BoardPrep\Simulation\HttpSimulator;

$http = new HttpSimulator(dirname(__DIR__, 2) . '/public/index.php');
$local = ['REMOTE_ADDR' => '127.0.0.1'];
$remote = ['REMOTE_ADDR' => '192.0.2.42'];

$page = $http->request('GET', '/question-audit', [], [], $local);
if ($page['status'] !== 200 || !str_contains($page['output'], 'Question Audit Center')) {
    throw new RuntimeException('Loopback developer access could not load the Question Audit Center.');
}
$questions = json_decode((string) file_get_contents($http->storagePath() . '/questions.json'), true);
$question = is_array($questions) ? reset($questions) : null;
if (!is_array($question) || !isset($question['id'])) {
    throw new RuntimeException('The isolated HTTP fixture has no question for the audit detail route.');
}
$detail = $http->request('GET', '/question-audit/question', [
    'id' => (string) $question['id'], 'source' => 'CANONICAL',
], [], $local);
if ($detail['status'] !== 200 || !str_contains($detail['output'], 'Current answer key')
    || !str_contains($detail['output'], 'Automated findings and historical review')
    || str_contains($detail['output'], 'AUDIT_OPERATION_FAILED')) {
    throw new RuntimeException('The local question audit detail view could not render the inspected question (HTTP '
        . $detail['status'] . '): ' . substr(strip_tags($detail['output']), 0, 360));
}
$storage = new \App\Storage\JsonStorage($http->storagePath());
$storage->replace('question-audit-findings', [[
    'id' => 'finding-export-fixture', 'question_key' => 'CANONICAL:' . (string) $question['id'],
    'question_id' => (string) $question['id'], 'source' => 'CANONICAL', 'approval_state' => 'ACTIVE',
    'board_id' => 'let', 'subject_id' => 'english', 'topic_id' => 'grammar',
    'category' => 'STRUCTURAL_INTEGRITY', 'code' => 'INVALID_ANSWER_KEY', 'severity' => 'CRITICAL',
    'classification' => 'AUTOMATED_CONFIRMED_DEFECT', 'status' => 'STALE', 'severity_reason' => 'Synthetic export severity basis.',
    'evidence' => 'Synthetic export evidence.', 'reason' => 'Synthetic export reason.',
    'audit_version' => \App\Services\Question\QuestionAuditService::RULE_VERSION,
    'detected_at' => '2026-12-01T00:00:00+00:00', 'last_seen_at' => '2026-12-02T00:00:00+00:00',
    'content_fingerprint' => str_repeat('a', 64), 'duplicate_group' => '',
]]);
$storage->replace('question-audit-review-state', [[
    'id' => 'CANONICAL:' . (string) $question['id'], 'review_status' => 'QUALIFIED_REVIEW_REQUIRED',
    'review_category' => 'STRUCTURAL_INTEGRITY', 'assigned_reviewer' => 'synthetic-reviewer',
    'source_status' => 'SOURCE_VERIFICATION_REQUIRED',
]]);
$csv = $http->request('GET', '/question-audit/export', ['format' => 'csv'], [], $local);
$csvRows = array_map(static fn(string $line): array => str_getcsv($line, ',', '"', ''), preg_split('/\r?\n/', trim((string) $csv['output'])) ?: []);
if ($csv['status'] !== 200 || count($csvRows) < 2
    || $csvRows[0][0] !== 'finding_id'
    || !in_array('finding_status', $csvRows[0], true)
    || !in_array('verification_classification', $csvRows[0], true)) {
    throw new RuntimeException('The authorized CSV export omitted stable finding identifiers, status, or classification (HTTP '
        . $csv['status'] . ', exit ' . $csv['exitCode'] . ', output ' . substr((string) $csv['output'], 0, 240)
        . ', stderr ' . substr((string) $csv['stderr'], 0, 240) . ').');
}
$csvIndexes = array_flip($csvRows[0]);
$csvFinding = $csvRows[1];
if (($csvFinding[$csvIndexes['finding_id']] ?? '') !== 'finding-export-fixture'
    || ($csvFinding[$csvIndexes['finding_status']] ?? '') !== 'STALE'
    || ($csvFinding[$csvIndexes['review_status']] ?? '') !== 'QUALIFIED_REVIEW_REQUIRED'
    || ($csvFinding[$csvIndexes['source_status']] ?? '') !== 'SOURCE_VERIFICATION_REQUIRED') {
    throw new RuntimeException('The CSV export confused finding state with reviewer or source-review state.');
}
$deniedPage = $http->request('GET', '/question-audit', [], [], $remote);
if ($deniedPage['status'] !== 404) {
    throw new RuntimeException('A non-loopback host could access the Question Audit Center.');
}
$deniedDetail = $http->request('GET', '/question-audit/question', [
    'id' => (string) $question['id'], 'source' => 'CANONICAL',
], [], $remote);
if ($deniedDetail['status'] !== 404) {
    throw new RuntimeException('A non-loopback host could inspect private audit question details.');
}
$deniedExport = $http->request('GET', '/question-audit/export?format=csv', [], [], $remote);
if ($deniedExport['status'] !== 404) {
    throw new RuntimeException('A non-loopback host could export private audit findings.');
}
$deniedRun = $http->request('POST', '/question-audit/run', [], ['mode' => 'all'], $remote);
if ($deniedRun['status'] !== 404) {
    throw new RuntimeException('A non-loopback host could start a private audit run.');
}
$missingCsrf = $http->request('POST', '/question-audit/run', [], ['mode' => 'all'], $local);
if ($missingCsrf['status'] !== 403) {
    throw new RuntimeException('A local audit run accepted a request without a valid CSRF token.');
}

echo "[PASS] The Question Audit Center, question details, and exports are loopback-only, and audit execution requires CSRF.\n";
