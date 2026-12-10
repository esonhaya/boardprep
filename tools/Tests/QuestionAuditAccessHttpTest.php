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
if ($page['status'] !== 200 || !str_contains($page['output'], 'Question Audit Center')
    || !str_contains($page['output'], 'Current open: confirmed') || !str_contains($page['output'], 'Stale history:')
    || !str_contains($page['output'], 'data-batch-size="' . \App\Services\Question\QuestionAuditService::BATCH_SIZE . '"')) {
    throw new RuntimeException('Loopback developer access could not load the Question Audit Center with distinct current and stale finding counts.');
}
$questions = json_decode((string) file_get_contents($http->storagePath() . '/questions.json'), true);
$question = is_array($questions) ? reset($questions) : null;
if (!is_array($question) || !isset($question['id'])) {
    throw new RuntimeException('The isolated HTTP fixture has no question for the audit detail route.');
}
$storage = new \App\Storage\JsonStorage($http->storagePath());
$question['content_blocks'] = [[
    'type' => 'table', 'columns' => ['Completed tasks', 'Assigned tasks'], 'rows' => [['7', '10']],
]];
foreach ($questions as &$questionRow) {
    if ((string) ($questionRow['id'] ?? '') === (string) $question['id']) $questionRow = $question;
}
unset($questionRow);
foreach ([999001, 999002] as $fixtureId) {
    $auditFixture = $question;
    $auditFixture['id'] = $fixtureId;
    $auditFixture['question'] = 'HTTP audit resume fixture ' . $fixtureId;
    $questions[] = $auditFixture;
}
$storage->replace('questions', $questions);
unset($questions);
$detail = $http->request('GET', '/question-audit/question', [
    'id' => (string) $question['id'], 'source' => 'CANONICAL',
], [], $local);
if ($detail['status'] !== 200 || !str_contains($detail['output'], 'Current answer key')
    || !str_contains($detail['output'], 'Automated findings and historical review')
    || !str_contains($detail['output'], 'Supporting material')
    || !str_contains($detail['output'], 'Completed tasks')
    || !str_contains($detail['output'], '>7</td>')
    || str_contains($detail['output'], 'AUDIT_OPERATION_FAILED')) {
    throw new RuntimeException('The local question audit detail view could not render the inspected question (HTTP '
        . $detail['status'] . '): ' . substr(strip_tags($detail['output']), 0, 360));
}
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
$jsonExport = $http->request('GET', '/question-audit/export', ['format' => 'json'], [], $local);
$jsonRows = json_decode((string) $jsonExport['output'], true);
if ($jsonExport['status'] !== 200 || !is_array($jsonRows) || !is_array($jsonRows['findings'] ?? null)
    || count($jsonRows['findings']) !== 1 || ($jsonRows['findings'][0]['id'] ?? '') !== 'finding-export-fixture') {
    throw new RuntimeException('The streamed JSON export was invalid or omitted the authorized finding.');
}
$syntheticId = (string) $question['id'];
$syntheticQuestion = $question;
$originalSyntheticHash = hash('sha256', json_encode($syntheticQuestion, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
$browserCookies = ['PHPSESSID' => 'question-audit-correction-fixture'];
$correctionPage = $http->request('GET', '/question-audit/question', [
    'id' => $syntheticId, 'source' => 'CANONICAL',
], [], $local, $browserCookies);
if ($correctionPage['status'] !== 200 || !str_contains($correctionPage['output'], 'Propose a correction')
    || preg_match('/name="csrf_token"\s+value="([^"]+)"/', $correctionPage['output'], $csrfMatch) !== 1) {
    throw new RuntimeException('The isolated question inspection view did not expose its correction form and CSRF token.');
}
foreach ((array) ($correctionPage['headers'] ?? []) as $header) {
    if (preg_match('/^Set-Cookie:\s*([A-Za-z0-9_]+)=([^;]+)/i', (string) $header, $cookieMatch) === 1) {
        $browserCookies[$cookieMatch[1]] = $cookieMatch[2];
    }
}
$correctionResponse = $http->request('POST', '/question-audit/correction', [], [
    'csrf_token' => html_entity_decode($csrfMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
    'question_id' => $syntheticId,
    'stem' => 'TEST ONLY: Which fixture option remains selected after review?',
    'choices' => ['Fixture option A', 'Fixture option B', 'Fixture option C', 'Fixture option D'],
    'answer' => 'Fixture option D',
    'explanation' => 'TEST ONLY: The synthetic fixture retains option D for workflow testing.',
    'subject_id' => 'mathematics', 'topic_id' => 'math-algebra',
    'reason' => 'Synthetic HTTP fixture verifies the correction route without changing canonical content.',
    'return' => '/question-audit',
], $local, $browserCookies);
$proposalRows = $storage->all('academic-correction-proposals');
$createdProposals = array_values(array_filter($proposalRows, static fn(array $proposal): bool => ($proposal['question_id'] ?? '') === $syntheticId));
$afterSynthetic = $storage->find('questions', $syntheticId);
if ($correctionResponse['status'] !== 303 || !str_contains((string) $correctionResponse['location'], 'proposal=question-audit-correction-')
    || count($createdProposals) !== 1 || ($createdProposals[0]['production_status'] ?? '') !== 'NONCANONICAL_PENDING_REVIEW'
    || !is_array($afterSynthetic)
    || hash('sha256', json_encode($afterSynthetic, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) !== $originalSyntheticHash) {
    throw new RuntimeException('The website correction route failed to create an unapproved proposal without changing canonical question content (HTTP '
        . $correctionResponse['status'] . ', location ' . (string) $correctionResponse['location'] . ').');
}
$canonicalBankBeforeAuditRun = hash('sha256', json_encode($storage->all('questions'), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
$auditRunResponse = $http->request('POST', '/question-audit/run', [], [
    'csrf_token' => html_entity_decode($csrfMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
    'mode' => 'question', 'selected_ids' => ['CANONICAL:999001', 'CANONICAL:999002'],
], $local, $browserCookies);
$auditRunPayload = json_decode((string) $auditRunResponse['output'], true);
if ($auditRunResponse['status'] !== 200 || empty($auditRunPayload['ok'])
    || (int) ($auditRunPayload['run']['total'] ?? 0) !== 2) {
    throw new RuntimeException('The authorized website could not start a bounded two-question audit run (HTTP '
        . $auditRunResponse['status'] . ', response ' . substr((string) $auditRunResponse['output'], 0, 500) . ').');
}
$siteAuditRunId = (string) ($auditRunPayload['run']['run_id'] ?? '');
$firstAuditBatch = $http->request('POST', '/question-audit/process', [], [
    'csrf_token' => html_entity_decode($csrfMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'limit' => '1',
], $local, $browserCookies);
$firstAuditPayload = json_decode((string) $firstAuditBatch['output'], true);
if ($firstAuditBatch['status'] !== 200 || empty($firstAuditPayload['ok'])
    || ($firstAuditPayload['run']['status'] ?? '') !== 'RUNNING'
    || (int) ($firstAuditPayload['run']['processed'] ?? 0) !== 1) {
    throw new RuntimeException('The website did not report partial progress for the bounded audit run.');
}
$cancelAuditResponse = $http->request('POST', '/question-audit/cancel', [], [
    'csrf_token' => html_entity_decode($csrfMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
], $local, $browserCookies);
$cancelAuditPayload = json_decode((string) $cancelAuditResponse['output'], true);
if ($cancelAuditResponse['status'] !== 200 || empty($cancelAuditPayload['ok'])
    || ($cancelAuditPayload['run']['status'] ?? '') !== 'CANCELLED') {
    throw new RuntimeException('The website did not persist the interrupted audit checkpoint.');
}
$resumedAuditPayload = null;
for ($guard = 0; $guard < 6; $guard++) {
    $resumeResponse = $http->request('POST', '/question-audit/process', [], [
        'csrf_token' => html_entity_decode($csrfMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'limit' => '1',
    ], $local, $browserCookies);
    $resumedAuditPayload = json_decode((string) $resumeResponse['output'], true);
    if ($resumeResponse['status'] !== 200 || empty($resumedAuditPayload['ok'])) {
        throw new RuntimeException('The website could not resume the interrupted audit checkpoint.');
    }
    if (($resumedAuditPayload['run']['status'] ?? '') === 'COMPLETED') break;
}
$canonicalBankAfterAuditRun = hash('sha256', json_encode($storage->all('questions'), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
if (($resumedAuditPayload['run']['status'] ?? '') !== 'COMPLETED'
    || (int) ($resumedAuditPayload['run']['processed'] ?? 0) !== 2
    || (int) ($resumedAuditPayload['run']['duplicate_processed'] ?? 0) !== 2
    || (int) ($resumedAuditPayload['run']['failed'] ?? -1) !== 0
    || (int) ($resumedAuditPayload['run']['resume_count'] ?? 0) !== 1
    || $canonicalBankAfterAuditRun !== $canonicalBankBeforeAuditRun) {
    throw new RuntimeException('The website resume flow did not reconcile the two-record audit without changing canonical content (run '
        . $siteAuditRunId . ').');
}
$investigationQuestion = '999001';
$investigationPage = $http->request('GET', '/question-audit/question', [
    'id' => $investigationQuestion, 'source' => 'CANONICAL',
], [], $local, $browserCookies);
if ($investigationPage['status'] !== 200 || preg_match('/name="csrf_token"\s+value="([^"]+)"/', $investigationPage['output'], $investigationCsrf) !== 1) {
    throw new RuntimeException('The question detail view did not expose its CSRF-protected investigation record form.');
}
$investigationResponse = $http->request('POST', '/question-audit/review', [], [
    'csrf_token' => html_entity_decode($investigationCsrf[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
    'question_id' => $investigationQuestion, 'question_key' => 'CANONICAL:' . $investigationQuestion,
    'source' => 'CANONICAL', 'action' => 'RECORD_INVESTIGATION',
    'classification' => 'AMBIGUOUS_OR_INCOMPLETE_QUESTION', 'method' => 'CONTENT_INSPECTION',
    'evidence_summary' => 'TEST ONLY: The synthetic question record has a deliberately incomplete context.',
    'remaining_uncertainty' => 'TEST ONLY: No real academic conclusion is asserted.',
], $local, $browserCookies);
$investigationState = $storage->find('question-audit-review-state', 'CANONICAL:' . $investigationQuestion);
$investigationDetailPage = $http->request('GET', '/question-audit/question', [
    'id' => $investigationQuestion, 'source' => 'CANONICAL',
], [], $local, $browserCookies);
if ($investigationResponse['status'] !== 303 || count($investigationState['academic_investigations'] ?? []) !== 1
    || !empty($investigationState['academic_investigations'][0]['human_verified'])
    || ($investigationState['academic_investigations'][0]['approval_status'] ?? '') !== 'NOT_APPROVED'
    || !str_contains($investigationDetailPage['output'], 'Question-specific academic investigation')
    || !str_contains($investigationDetailPage['output'], 'TEST ONLY: The synthetic question record has a deliberately incomplete context.')) {
    throw new RuntimeException('The website did not persist and display investigation evidence while keeping it unverified and unapproved.');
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

echo "[PASS] Loopback-only Audit Center/details/exports, CSRF-protected execution, distinct CSV review states, and an isolated noncanonical correction proposal that leaves the question unchanged.\n";
