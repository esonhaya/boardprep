<?php

declare(strict_types=1);

require_once __DIR__ . '/Support/StaticStorageFixture.php';

$root = dirname(__DIR__, 2);
$fixture = StaticStorageFixture::create($root, 'question-audit-center');
$cleanupFixtureOnShutdown = true;
register_shutdown_function(static function () use ($fixture, &$cleanupFixtureOnShutdown): void {
    if (!$cleanupFixtureOnShutdown) return;
    $real = realpath($fixture);
    $tmp = realpath(sys_get_temp_dir());
    if (!is_string($real) || !is_string($tmp) || !str_starts_with($real, $tmp . DIRECTORY_SEPARATOR)
        || !str_starts_with(basename($real), 'boardprep-question-audit-center-')) return;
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
    'APP_SESSION_PATH' => $fixture . '/sessions', 'BOARDPREP_ACCOUNTS_ENABLED' => 'true',
] as $key => $value) { putenv($key . '=' . $value); $_ENV[$key] = $value; }
@mkdir($fixture . '/sessions', 0700, true);
require_once $root . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();
\App\Core\App::boot();
$json = new \App\Storage\JsonStorage($fixture);
\App\Core\App::container()->bind(\App\Contracts\StorageInterface::class, static fn() => $json);

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException('Question Audit Center test failed: ' . $message);
};
$assert(\App\Services\Study\StudyLibraryService::canonicalLessonSubjectId('mechanical-engineering', 'b644-me-subject-mathematics') === 'mathematics'
    && \App\Services\Study\StudyLibraryService::canonicalLessonSubjectId('mechanical-engineering', 'b644-me-subject-power-plant-engineering') === 'power-plant-engineering'
    && \App\Services\Study\StudyLibraryService::canonicalLessonSubjectId('mechanical-engineering', 'b644-me-subject-machine-design-materials-shop-practice') === 'machine-design-materials-shop-practice',
    'historical ME subject aliases resolve to the matching study library subjects');
$expectFailure = static function (callable $operation, string $messagePart, string $label) use ($assert): Throwable {
    try { $operation(); }
    catch (Throwable $exception) {
        $assert(str_contains($exception->getMessage(), $messagePart), $label . ' failed for the wrong reason: ' . $exception->getMessage());
        return $exception;
    }
    throw new RuntimeException('Question Audit Center test failed: ' . $label . ' was accepted.');
};
$makeQuestion = static function (int $id, string $stem, array $choices, string $answer, string $status = 'active', bool $complete = true): array {
    $question = [
        'id' => $id, 'board' => 'let', 'status' => $status, 'source' => 'manual',
        'taxonomy' => [
            'board_id' => 'let', 'subject_id' => 'english',
            'domain_id' => 'english-reading-comprehension', 'topic_id' => 'english-inference',
            'concept_id' => 'english-inference-evidence',
        ],
        'difficulty' => 'medium', 'question' => $stem, 'choices' => $choices,
        'answer' => $answer, 'explanation' => $complete ? 'The cited evidence supports only the stated inference and does not establish an unobserved cause.' : '',
        'source_ids' => [],
    ];
    if (!$complete) unset($question['difficulty']);
    return $question;
};
$stem = 'Which conclusion is directly supported by the reported evidence?';
$a = 'The evidence supports the limited conclusion stated in the report.';
$b = 'The evidence proves a cause that the report did not examine.';
$c = 'The evidence is unrelated to the reported outcome.';
$d = 'No conclusion is possible from any observation.';
$equivalentStem = 'Which response is most directly supported by this evidence?';
$equivalentChoices = ['A limited conclusion supported by the report.', 'A cause not examined in the report.', 'A conclusion unrelated to the observations.', 'No evidence is available.'];
$duplicateIdOne = $makeQuestion(999006, 'Which rule applies to this first synthetic record?', [$a, $b, $c, $d], $a);
$duplicateIdTwo = $makeQuestion(999006, 'Which rule applies to this second synthetic record?', [$a, $b, $c, $d], $a);
$duplicateChoiceIds = $makeQuestion(999007, 'Which listed response is supported?', [$a, $b, $c, $d], $a);
$duplicateChoiceIds['choices'] = [
    ['id' => 'answer', 'text' => $a], ['id' => 'answer', 'text' => $b],
    ['id' => 'c', 'text' => $c], ['id' => 'd', 'text' => $d],
];
$numericQuestion = $makeQuestion(999008, 'Calculate the distance using the stated rate and time.', ['64', '60', '70', '80'], '60');
$numericQuestion['calculation'] = ['operation' => 'rate_times_time', 'inputs' => [8, 8], 'expected' => 60];
$numericAnswerMismatch = $makeQuestion(999009, 'Calculate the distance using the stated rate and time for this separate fixture.', ['64', '60', '70', '80'], '60');
$numericAnswerMismatch['calculation'] = ['operation' => 'rate_times_time', 'inputs' => [8, 8], 'expected' => 64];
$mathSignChoices = $makeQuestion(999010, 'The distractor is 4n−3. Which expression represents the stated quantity?', ['4n−3', '4n+3', 'n+7', '3n+4'], '4n+3');
$mathSignChoices['explanation'] = 'Option B is correct because the positive constant is added to four groups.';
$mathSpacingDuplicate = $makeQuestion(999011, 'Which expression is repeated in the options?', ['4n + 3', '4n+3', 'n+7', '3n+4'], '4n+3');
$radicalDistinctChoice = $makeQuestion(999012, 'Which response is a distinct radical value?', ['5', '√5', '∞', '25'], '√5');
$radicalDistinctChoice['explanation'] = 'Option B is correct because the radical sign remains part of the value.';
$punctuationDistinctChoices = $makeQuestion(999013, 'Which punctuation completes the sentence?', [
    'The museum opened in 1910; however, its catalog was published in 1912.',
    'The museum opened in 1910; however its catalog was published in 1912.',
    'The museum opened in 1910 however, its catalog was published in 1912.',
    'The museum opened in 1910, however its catalog was published in 1912.',
], 'The museum opened in 1910; however, its catalog was published in 1912.');
$percentEquivalent = $makeQuestion(999014, 'Which percentage is equal to the calculated decimal?', ['70%', '0.65', '75%', '0.8'], '70%');
$percentEquivalent['explanation'] = 'The computed decimal is 0.70, which is 70%. The final answer is 70%.';
$exactDuplicateOne = $makeQuestion(999017, 'What is 2 + 2?', ['4', '3', '5', '6'], '4');
$exactDuplicateTwo = $makeQuestion(999018, 'What is 2 + 2?', ['4', '3', '5', '6'], '4');
$reorderedDuplicate = $makeQuestion(999019, 'What is 2 + 2?', ['3', '4', '6', '5'], '4');
$explicitNumericConflict = $makeQuestion(999015, 'Which value is the result of the stated operation?', ['12', '15', '10', '18'], '12');
$explicitNumericConflict['explanation'] = 'The final answer is 15.';
$contrastWordsOnly = $makeQuestion(999016, 'Which limited conclusion is supported by the report?', [$a, $b, $c, $d], $a);
$contrastWordsOnly['explanation'] = 'The caveat matters, but it does not erase the observation. Thus the conclusion stays limited to the report.';
$draftQuestion = $makeQuestion(999003, 'Calculate the result from the missing data.', [], 'not-a-choice', 'draft', false);
$draftQuestion['calculation_required'] = true;
$questions = [
    $makeQuestion(999001, $stem, [$a, $b, $c, $d], $a),
    $makeQuestion(999002, $stem, [$d, $c, $b, $a], $b),
    $draftQuestion,
    $makeQuestion(999004, $equivalentStem, $equivalentChoices, $equivalentChoices[0]),
    $makeQuestion(999005, $equivalentStem, $equivalentChoices, 'A'),
    $duplicateIdOne,
    $duplicateChoiceIds,
    $numericQuestion,
    $numericAnswerMismatch,
    $mathSignChoices,
    $mathSpacingDuplicate,
    $radicalDistinctChoice,
    $punctuationDistinctChoices,
    $percentEquivalent,
    $exactDuplicateOne,
    $exactDuplicateTwo,
    $reorderedDuplicate,
    $explicitNumericConflict,
    $contrastWordsOnly,
];
$json->replace('questions', $questions);
$canonicalHash = hash('sha256', json_encode($json->all('questions'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

$firstProposal = \App\Services\Question\AcademicReviewProposalService::find('9124');
$assert(is_array($firstProposal), 'The synthetic proposal revision fixture could not find its B695 proposal.');
$proposalReviewerId = 'account-' . bin2hex(random_bytes(16));
$json->replace('academic-reviewer-authorizations', [[
    'id' => 'audit-test-proposal-editor-grant', 'account_id' => $proposalReviewerId, 'authorization_status' => 'ACTIVE',
    'qualification_type' => 'SUBJECT_EXPERT', 'qualification_reference' => 'synthetic proposal revision test only',
    'authorized_by' => 'test fixture', 'authorized_at' => gmdate(DATE_ATOM), 'expires_at' => '2099-12-31T23:59:59+00:00',
    'scopes' => [['board_id' => (string) $firstProposal['board_id'], 'subject_id' => (string) $firstProposal['subject_id'], 'capabilities' => ['REVIEW', 'EDIT_PROPOSAL']]],
]]);
$proposalId = (string) $firstProposal['id'];
$proposalWorkflow = new \App\Services\Question\AcademicReviewWorkflowService($json, \App\Services\Question\AcademicReviewProposalService::all(), new \App\Services\Question\AcademicReviewerAuthorizationService($json), $fixture);
$proposalVersion = $proposalWorkflow->version($proposalId);
$proposalWorkflow->assign($proposalId, $proposalReviewerId, $proposalVersion);
$proposalVersion = $proposalWorkflow->version($proposalId);
$proposalWorkflow->startReview($proposalId, $proposalReviewerId, $proposalVersion);
$proposalVersion = $proposalWorkflow->version($proposalId);
$proposalWorkflow->decide($proposalId, $proposalReviewerId, ['proposal_version' => $proposalVersion, 'decision' => 'REQUEST_REVISION', 'rationale' => 'Synthetic fixture requests one test-only revision to validate audit inventory freshness.']);
$proposalVersion = $proposalWorkflow->version($proposalId);
$revisedProposalContent = (array) $firstProposal['proposed_question'];
$revisedProposalContent['stem'] .= ' [synthetic audit revision]';
$proposalWorkflow->recordRevision($proposalId, $proposalReviewerId, $proposalVersion, $revisedProposalContent, 'Synthetic test-only revision validates latest proposal auditing and does not alter canonical question content.');

$audit = new \App\Services\Question\QuestionAuditService($json, $fixture);
$start = $audit->startRun([], 'all');
$startMetrics = $audit->startPerformanceMetrics();
$assert(($startMetrics['start_run_ms'] ?? 0) > 0 && ($startMetrics['peak_memory_bytes'] ?? 0) > 0, 'Audit start performance metrics were not recorded.');
$assert($start['total'] === 295, 'Full inventory did not include all nineteen canonical fixture records plus the 276 pending B695 proposals.');
$run = $start;
for ($guard = 0; $guard < 20 && $run['status'] === 'RUNNING'; $guard++) $run = $audit->processBatch(250);
$assert($run['status'] === 'COMPLETED' && $run['processed'] === 295 && $run['failed'] === 0, 'Full synthetic audit did not complete and reconcile.');
$summary = $audit->summary();
$assert($summary['audited_questions'] === 295 && $summary['coverage_percent'] === 100.0, 'Audit coverage did not reconcile with the complete inventory: ' . json_encode(['audited' => $summary['audited_questions'], 'coverage' => $summary['coverage_percent'], 'records' => $summary['total_auditable_records'], 'stale' => $summary['stale_questions']]));
$assert($summary['question_states']['ACTIVE'] === 18 && $summary['question_states']['DRAFT'] === 1 && $summary['question_states']['PENDING_PROPOSAL'] === 276, 'Canonical and pending proposal states were not kept separate.');
$assert($summary['canonical_questions'] === 19 && $summary['pending_proposals'] === 276 && $summary['total_proposal_revisions'] === 1 && $summary['total_auditable_records'] === 295, 'Canonical questions, proposal records, proposal revisions, and auditable records were conflated.');
$revisedProposalDetail = $audit->questionDetail('9124', 'PENDING_PROPOSAL');
$assert(is_array($revisedProposalDetail) && str_contains((string) $revisedProposalDetail['question']['question'], '[synthetic audit revision]')
    && (int) ($revisedProposalDetail['raw']['_audit_current_revision_number'] ?? 0) === 1,
    'The audit inventory did not read the current proposal revision without duplicating the proposal record.');
$questionList = $audit->questionsPage(['verification_state' => 'AUTOMATED_CONFIRMED_DEFECT', 'question_per_page' => 10]);
$assert($questionList['total'] > 0 && count($questionList['items']) <= 10
    && count(array_filter($questionList['items'], static fn(array $item): bool => !in_array('AUTOMATED_CONFIRMED_DEFECT', $item['verification_states'] ?? [], true))) === 0,
    'Question-level verification status did not provide an actionable, paginated inventory list.');
$assert($summary['pending_academic_proposals'] === 276 && $summary['pending_correction_proposals'] === 0, 'Historical academic proposals were conflated with correction proposals.');
$assert($summary['boards'][0]['label'] !== '' && count($summary['boards']) === 10, 'The dashboard summary omitted one or more of the ten boards.');
$summaryRecords = array_column($json->all('question-audit-records'), null, 'id');
$summaryFindings = $json->all('question-audit-findings');
$expectedCurrentOpenClassifications = 0;
$expectedStaleClassifications = 0;
foreach ($summaryFindings as $finding) {
    $status = (string) ($finding['status'] ?? '');
    if ($status === 'STALE') $expectedStaleClassifications++;
    $linked = $summaryRecords[(string) ($finding['audit_record_id'] ?? '')] ?? null;
    if (in_array($status, ['OPEN', 'REOPENED'], true)
        && ($finding['audit_version'] ?? '') === \App\Services\Question\QuestionAuditService::RULE_VERSION
        && is_array($linked) && ($linked['audit_status'] ?? '') !== 'STALE'
        && ($linked['audit_version'] ?? '') === \App\Services\Question\QuestionAuditService::RULE_VERSION
        && ($linked['content_fingerprint'] ?? '') === ($finding['content_fingerprint'] ?? '')) $expectedCurrentOpenClassifications++;
}
$actualCurrentOpenClassifications = array_sum(array_map(static fn(array $board): int => array_sum((array) ($board['active_classifications'] ?? [])), $summary['boards']));
$actualStaleClassifications = array_sum(array_map(static fn(array $board): int => array_sum((array) ($board['stale_classifications'] ?? [])), $summary['boards']));
$assert($actualCurrentOpenClassifications === $expectedCurrentOpenClassifications
    && $actualStaleClassifications === $expectedStaleClassifications,
    'Board-level current-open and stale-history class counts do not reconcile to their underlying findings.');
$assert(hash_equals($canonicalHash, hash('sha256', json_encode($json->all('questions'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))), 'An audit run changed canonical question content.');
$records = $json->all('question-audit-records');
$findings = $json->all('question-audit-findings');
$assert(count($records) === 295 && count(array_unique(array_column($records, 'id'))) === 295, 'Not every fixture question and proposal received one stable audit record.');
$assert(count(array_filter($records, static function (array $record): bool {
    $checks = array_column((array) ($record['coverage_checks'] ?? []), null, 'check');
    return ($checks['DUPLICATE_SIMILARITY']['status'] ?? '') === 'CHECKED'
        && ($checks['SOURCE_EVIDENCE']['status'] ?? '') === 'SOURCE_VERIFICATION_REQUIRED'
        && ($record['academic_verification_status'] ?? '') === 'QUALIFIED_REVIEW_REQUIRED'
        && ($record['source_verification_status'] ?? '') === 'SOURCE_VERIFICATION_REQUIRED';
})) === 295, 'Completed duplicate or source-verification coverage was not persisted on every question record.');
$registryCodes = array_column(\App\Services\Question\QuestionAuditService::ruleRegistry(), 'code');
$findingCodes = array_values(array_unique(array_column($findings, 'code')));
$assert(count($registryCodes) >= 50 && count($registryCodes) === count(array_unique($registryCodes)), 'The versioned audit registry is incomplete or contains duplicate rule IDs.');
$assert(array_diff($findingCodes, $registryCodes) === [], 'A produced finding code is missing from the versioned audit registry: ' . implode(', ', array_diff($findingCodes, $registryCodes)));
$registryByCode = array_column(\App\Services\Question\QuestionAuditService::ruleRegistry(), null, 'code');
foreach ($findings as $finding) {
    $rule = $registryByCode[(string) ($finding['code'] ?? '')] ?? null;
    $assert(is_array($rule) && ($rule['category'] ?? '') === ($finding['category'] ?? '') && ($rule['classification'] ?? '') === ($finding['classification'] ?? ''), 'A finding category or verification class differs from its versioned rule registry entry: ' . (string) ($finding['code'] ?? 'UNKNOWN'));
}
$findingIds = array_column($findings, 'id');
$assert(count($findingIds) === count(array_unique($findingIds)), 'Repeated findings accumulated duplicate IDs.');
$getDuplicateFinding = static function (string $questionId, string $code) use ($findings): ?array {
    foreach ($findings as $finding) if (($finding['question_id'] ?? '') === $questionId && ($finding['code'] ?? '') === $code) return $finding;
    return null;
};
$exactOneFinding = $getDuplicateFinding('999017', 'EXACT_DUPLICATE');
$exactTwoFinding = $getDuplicateFinding('999018', 'EXACT_DUPLICATE');
$reorderedOneFinding = $getDuplicateFinding('999017', 'REORDERED_CHOICE_DUPLICATE');
$assert(is_array($exactOneFinding) && is_array($exactTwoFinding) && is_array($reorderedOneFinding)
    && ($exactOneFinding['duplicate_group'] ?? '') === ($exactTwoFinding['duplicate_group'] ?? '')
    && ($exactOneFinding['duplicate_group'] ?? '') !== ($reorderedOneFinding['duplicate_group'] ?? '')
    && str_contains((string) ($reorderedOneFinding['evidence'] ?? ''), '999019')
    && !str_contains((string) ($reorderedOneFinding['evidence'] ?? ''), '999018'),
    'Exact duplicate groups were incorrectly repeated as reordered-choice warnings: ' . json_encode([$exactOneFinding, $exactTwoFinding, $reorderedOneFinding], JSON_UNESCAPED_SLASHES));
$assert(count(array_filter($findings, static fn(array $finding): bool => ($finding['code'] ?? '') === 'CONFLICTING_DUPLICATE_ANSWER')) >= 2, 'Reordered duplicate choices with different keyed answers were not surfaced as a review cue.');
$assert(count(array_filter($findings, static fn(array $finding): bool => ($finding['question_id'] ?? '') === '999003' && ($finding['code'] ?? '') === 'INVALID_ANSWER_KEY')) === 1, 'An invalid answer key was not detected.');
$assert(count(array_filter($findings, static fn(array $finding): bool => ($finding['question_id'] ?? '') === '999003' && ($finding['code'] ?? '') === 'MISSING_EXPLANATION')) === 1, 'A missing explanation was not detected.');
$assert(count(array_filter($findings, static fn(array $finding): bool => ($finding['question_id'] ?? '') === '999007' && ($finding['code'] ?? '') === 'DUPLICATE_CHOICE_IDS')) === 1, 'Duplicate answer-choice IDs were not reported.');
$assert(count(array_filter($findings, static fn(array $finding): bool => ($finding['question_id'] ?? '') === '999008' && ($finding['code'] ?? '') === 'NUMERICAL_FORMULA_METADATA_MISMATCH')) === 1, 'A deterministic mismatch in a supported formula record was not surfaced.');
$assert(count(array_filter($findings, static fn(array $finding): bool => ($finding['question_id'] ?? '') === '999009' && ($finding['code'] ?? '') === 'NUMERICAL_ANSWER_METADATA_DISAGREEMENT' && ($finding['classification'] ?? '') === 'QUALIFIED_REVIEW_REQUIRED')) === 1, 'A numeric answer disagreement was not retained as a qualified review cue.');
$assert(count(array_filter($findings, static fn(array $finding): bool => ($finding['question_id'] ?? '') === '999010' && ($finding['code'] ?? '') === 'DUPLICATE_ANSWER_CHOICES')) === 0, 'Mathematically distinct positive and negative choices were falsely marked as duplicates.');
$assert(count(array_filter($findings, static fn(array $finding): bool => ($finding['question_id'] ?? '') === '999010' && ($finding['code'] ?? '') === 'INVALID_ANSWER_KEY')) === 0, 'A signed algebraic answer did not resolve to its matching choice.');
$assert(count(array_filter($findings, static fn(array $finding): bool => ($finding['question_id'] ?? '') === '999010' && ($finding['code'] ?? '') === 'ANSWER_EXPLANATION_CONFLICT_CUE')) === 0, 'Answer-option resolution collapsed distinct positive and negative choices.');
$assert(count(array_filter($findings, static fn(array $finding): bool => ($finding['question_id'] ?? '') === '999010' && ($finding['code'] ?? '') === 'POSSIBLE_ANSWER_LEAKAGE')) === 0, 'A distractor with a different mathematical sign was mistaken for a leaked keyed answer.');
$assert(count(array_filter($findings, static fn(array $finding): bool => ($finding['question_id'] ?? '') === '999011' && ($finding['code'] ?? '') === 'DUPLICATE_ANSWER_CHOICES')) === 1, 'Equivalent duplicate math choices with spacing variation were missed.');
$assert(count(array_filter($findings, static fn(array $finding): bool => ($finding['question_id'] ?? '') === '999012' && ($finding['code'] ?? '') === 'DUPLICATE_ANSWER_CHOICES')) === 0, 'A radical sign was stripped so a distinct radical and integer choice were falsely marked as duplicates.');
$assert(count(array_filter($findings, static fn(array $finding): bool => ($finding['question_id'] ?? '') === '999012' && in_array(($finding['code'] ?? ''), ['EMPTY_CHOICE', 'INVALID_ANSWER_KEY', 'ANSWER_EXPLANATION_CONFLICT_CUE'], true))) === 0, 'A symbolic choice was treated as empty or failed answer-key resolution.');
$assert(count(array_filter($findings, static fn(array $finding): bool => ($finding['question_id'] ?? '') === '999013' && ($finding['code'] ?? '') === 'DUPLICATE_ANSWER_CHOICES')) === 0, 'Punctuation-sensitive grammar choices were falsely marked as duplicates.');
$assert(count(array_filter($findings, static fn(array $finding): bool => ($finding['question_id'] ?? '') === '999014' && ($finding['code'] ?? '') === 'NUMERIC_EXPLANATION_MISMATCH_CUE')) === 0, 'Equivalent decimal and percentage expressions were falsely marked as a numeric conflict.');
$assert(count(array_filter($findings, static fn(array $finding): bool => ($finding['question_id'] ?? '') === '999015' && ($finding['code'] ?? '') === 'NUMERIC_EXPLANATION_MISMATCH_CUE')) === 1, 'An explicit final numeric result that differs from the keyed answer was not surfaced.');
$assert(count(array_filter($findings, static fn(array $finding): bool => ($finding['question_id'] ?? '') === '999016' && ($finding['code'] ?? '') === 'EXPLANATION_CONTRADICTION_REVIEW')) === 0, 'Contrast and conclusion words alone were falsely treated as a contradiction.');
$assert(count(array_filter($findings, static fn(array $finding): bool => in_array(($finding['code'] ?? ''), ['QUALIFIED_CONTENT_REVIEW', 'SOURCE_CLAIM_REVIEW_REQUIRED'], true))) === 0, 'Generic unverified academic/source obligations were emitted as per-question actionable findings.');
$equivalentConflict = array_filter($findings, static fn(array $finding): bool => in_array(($finding['question_id'] ?? ''), ['999004', '999005'], true) && ($finding['code'] ?? '') === 'CONFLICTING_DUPLICATE_ANSWER');
$assert($equivalentConflict === [], 'Equivalent correct choices represented by answer text and option letter were falsely labeled conflicting.');
$numericRecord = $json->find('question-audit-records', 'qar-' . hash('sha256', 'CANONICAL:999008'));
$numericChecks = array_column((array) ($numericRecord['coverage_checks'] ?? []), null, 'check');
$assert(($numericChecks['NUMERICAL_CALCULATION']['status'] ?? '') === 'CHECKED', 'Numerical calculation coverage was not persisted for a supported model.');
$ruleChangeKey = 'CANONICAL:999003';
$ruleChangeRecordId = 'qar-' . hash('sha256', $ruleChangeKey);
$ruleChangeRecord = $json->find('question-audit-records', $ruleChangeRecordId);
$ruleChangeFinding = null;
foreach ($findings as $finding) if (($finding['question_key'] ?? '') === $ruleChangeKey && ($finding['code'] ?? '') === 'INVALID_ANSWER_KEY') { $ruleChangeFinding = $finding; break; }
$assert(is_array($ruleChangeRecord) && is_array($ruleChangeFinding), 'A synthetic issue was unavailable for the audit-rule version transition.');
$ruleChangeRecord['audit_version'] = '0.9.0';
$json->update('question-audit-records', $ruleChangeRecordId, $ruleChangeRecord);
$ruleChangeRun = $audit->startRun(['question_id' => '999003', 'source' => 'CANONICAL'], 'question', ['999003']);
while ($ruleChangeRun['status'] === 'RUNNING') $ruleChangeRun = $audit->processBatch(1);
$ruleChangeRecord = $json->find('question-audit-records', $ruleChangeRecordId);
$ruleChangeFinding = $json->find('question-audit-findings', (string) $ruleChangeFinding['id']);
$ruleChangeChecks = array_column((array) ($ruleChangeRecord['coverage_checks'] ?? []), null, 'check');
$assert(($ruleChangeRecord['audit_version'] ?? '') === \App\Services\Question\QuestionAuditService::RULE_VERSION
    && ($ruleChangeChecks['DUPLICATE_SIMILARITY']['status'] ?? '') === 'CHECKED'
    && ($ruleChangeChecks['SOURCE_EVIDENCE']['status'] ?? '') === 'SOURCE_VERIFICATION_REQUIRED'
    && ($ruleChangeFinding['status'] ?? '') === 'OPEN'
    && !isset($ruleChangeFinding['stale_from_status']), 'A rules-only re-audit left coverage pending or reopened an unchanged finding.');
$page = $audit->findingsPage(['category' => 'DUPLICATE_SIMILARITY', 'per_page' => 10, 'page' => 1, 'sort' => 'SEVERITY']);
$assert($page['total'] > 0 && count($page['items']) <= 10, 'Duplicate findings filters or pagination did not work.');
$sourceTasks = $audit->findingsPage(['queue' => 'SOURCE_TASKS', 'status' => 'OPEN', 'per_page' => 100]);
$assert($sourceTasks['total'] > 0 && count(array_filter($sourceTasks['items'], static fn(array $row): bool => ($row['category'] ?? '') !== 'SOURCE_EVIDENCE' || ($row['code'] ?? '') === 'SOURCE_CLAIM_REVIEW_REQUIRED')) === 0, 'The specific source-task queue included generic unverified-status cues or non-source findings.');
$export = $audit->findingsForExport([], ['CANONICAL:999001']);
$assert($export !== [] && count(array_filter($export, static fn(array $row): bool => ($row['question_id'] ?? '') === '999001')) > 0, 'Selected question export did not resolve by question and source ID.');
$streamedExport = iterator_to_array($audit->iterateFindingsForExport([], ['CANONICAL:999001']), false);
$assert($streamedExport === $export, 'Streaming finding export changed selected export rows or ordering.');
$detail = $audit->questionDetail('999001', 'CANONICAL');
$assert(is_array($detail) && count($detail['related_questions']) > 0, 'Question inspection did not show related duplicate candidates.');
$canonicalBeforeInvestigation = $json->find('questions', '999001');
$investigationInput = [
    'investigation_key' => 'synthetic-calculation-999001', 'batch' => 781,
    'classification' => 'SUPPORTED_BY_REPRODUCIBLE_CALCULATION', 'method' => 'REPRODUCIBLE_CALCULATION',
    'evidence_summary' => 'The displayed rate and time produce the recorded keyed answer under the stated constant-rate assumption.',
    'calculation' => 'Distance = rate × time = 8 km/h × 7.5 h = 60 km; the 60 km answer choice is keyed.',
    'remaining_uncertainty' => 'This arithmetic check does not establish whether the real-world constant-rate assumption is appropriate.',
];
$investigation = $audit->recordAcademicInvestigation('CANONICAL:999001', 'local-developer', $investigationInput);
$duplicateInvestigation = $audit->recordAcademicInvestigation('CANONICAL:999001', 'local-developer', $investigationInput);
$investigationDetail = $audit->questionDetail('999001', 'CANONICAL');
$investigatedQuestions = $audit->questionsPage(['verification_state' => 'ACADEMIC_INVESTIGATION_RECORDED', 'question_per_page' => 10]);
$investigationSummary = $audit->summary()['academic_investigation_progress'];
$investigationAuditRecordId = 'qar-' . hash('sha256', 'CANONICAL:999001');
$assert(($investigation['human_verified'] ?? true) === false
    && ($investigation['approval_status'] ?? '') === 'NOT_APPROVED'
    && ($duplicateInvestigation['id'] ?? '') === ($investigation['id'] ?? '')
    && count($investigationDetail['review_state']['academic_investigations'] ?? []) === 1
    && ($json->find('questions', '999001') === $canonicalBeforeInvestigation)
    && empty($json->find('question-audit-records', $investigationAuditRecordId)['human_verified'])
    && $investigatedQuestions['total'] === 1 && $investigatedQuestions['items'][0]['investigation_count'] === 1
    && $investigationSummary['unique_questions_inspected'] === 1
    && $investigationSummary['questions_independently_calculated'] === 1
    && $investigationSummary['questions_supported_by_evidence'] === 1
    && $investigationSummary['new_questions_inspected_this_batch'] === 1,
    'Investigation evidence was not idempotently persisted, visible in the site inventory, or kept separate from canonical changes and human verification.');
$duplicateInputs = [
    'batch' => 781, 'classification' => 'DUPLICATE_OR_REDUNDANT', 'method' => 'DUPLICATE_CONTENT_COMPARISON',
    'evidence_summary' => 'Synthetic fixture: the two question snapshots are exact duplicates for progress-metric verification only.',
    'remaining_uncertainty' => 'Synthetic fixture only; no real question consolidation is proposed.',
    'duplicate_group' => 'synthetic-duplicate-group-999001-999002', 'related_question_ids' => ['999001', '999002'],
];
$audit->recordAcademicInvestigation('CANONICAL:999001', 'local-developer', $duplicateInputs + ['investigation_key' => 'synthetic-duplicate-999001']);
$audit->recordAcademicInvestigation('CANONICAL:999002', 'local-developer', $duplicateInputs + ['investigation_key' => 'synthetic-duplicate-999002']);
$duplicateProgress = $audit->summary()['academic_investigation_progress'];
$assert(($duplicateProgress['duplicate_groups_reviewed'] ?? -1) === 1
    && ($duplicateProgress['duplicate_questions_reviewed'] ?? -1) === 2
    && ($duplicateProgress['potential_excess_copies'] ?? -1) === 1
    && !array_key_exists('confirmed_redundant_questions', $duplicateProgress),
    'Duplicate investigation progress did not separate compared records, group count, and potential copies from a confirmed redundancy conclusion.');
$expectFailure(fn() => $audit->recordAcademicInvestigation('CANONICAL:999001', 'local-developer', [
    'classification' => 'SUPPORTED_BY_ACCESSED_SOURCE', 'method' => 'AUTHORITATIVE_SOURCE',
    'evidence_summary' => 'A source result without any reference details.', 'remaining_uncertainty' => 'No source locator was provided.',
]), 'INVESTIGATION_SOURCE_DETAILS_REQUIRED', 'source investigation without an accessed source locator');

$single = $audit->startRun(['question_id' => '999001', 'source' => 'CANONICAL'], 'question', ['999001']);
$assert($single['total'] === 1, 'Single-question audit did not honor its question ID and source.');
$single = $audit->processBatch(1);
while ($single['status'] === 'RUNNING') $single = $audit->processBatch(1);
$assert($single['status'] === 'COMPLETED', 'Single-question audit did not complete.');
$idsAfterRerun = array_column($json->all('question-audit-findings'), 'id');
$assert(count($idsAfterRerun) === count(array_unique($idsAfterRerun)), 'Rerunning a question duplicated findings.');
$audit->reviewAction('CANONICAL:999002', 'SET_REVIEW_CATEGORY', 'local-developer', ['review_category' => 'ACADEMIC_SCOPE']);
$categoryPage = $audit->findingsPage(['question_id' => '999002', 'review_category' => 'ACADEMIC_SCOPE']);
$assert($categoryPage['total'] > 0 && ($json->find('question-audit-review-state', 'CANONICAL:999002')['review_category'] ?? '') === 'ACADEMIC_SCOPE', 'Review-category assignment or findings filter failed.');

$recordId = 'qar-' . hash('sha256', 'CANONICAL:999001');
$record = $json->find('question-audit-records', $recordId);
$sourceFinding = null;
foreach ($json->all('question-audit-findings') as $finding) if (($finding['question_key'] ?? '') === 'CANONICAL:999001' && ($finding['code'] ?? '') === 'MISSING_SOURCE_REFERENCE') { $sourceFinding = $finding; break; }
$assert(is_array($record) && is_array($sourceFinding) && ($record['academic_verification_status'] ?? '') === 'QUALIFIED_REVIEW_REQUIRED', 'Question-level academic/source review obligations or specific source findings were not recorded.');
$audit->reviewAction('CANONICAL:999001', 'MARK_REVIEW', 'local-developer', []);
$expectFailure(fn() => $audit->reviewAction('CANONICAL:999001', 'RESOLVE', 'unqualified-reviewer', ['finding_id' => $sourceFinding['id'], 'reason' => 'Synthetic test review without authorization.']), 'REVIEWER_NOT_AUTHORIZED', 'unqualified finding closure');
$expectFailure(fn() => $audit->reviewAction('CANONICAL:999001', 'VERIFY_ACADEMICALLY', 'unqualified-reviewer', ['reason' => 'Synthetic test verification without authorization, with enough text.', 'source_basis' => 'Synthetic test source identifier, section 2, paragraph 3.']), 'REVIEWER_NOT_AUTHORIZED', 'unqualified academic verification');
$expectFailure(fn() => $audit->reviewAction('CANONICAL:999001', 'VERIFY_SOURCE', 'unqualified-reviewer', ['source_title' => 'Synthetic fixture', 'source_section' => 'Section 1', 'source_edition' => 'Test edition', 'verification_date' => gmdate('Y-m-d'), 'verification_outcome' => 'SUPPORTS', 'source_evidence' => 'Synthetic evidence with enough length for validation only.', 'remaining_uncertainty' => 'Synthetic test only.']), 'REVIEWER_NOT_AUTHORIZED', 'unauthorized source verification');
$reviewerId = 'account-' . bin2hex(random_bytes(16));
$reviewerGrant = [
    'id' => 'audit-test-reviewer-grant', 'account_id' => $reviewerId, 'authorization_status' => 'ACTIVE',
    'qualification_type' => 'SUBJECT_EXPERT', 'qualification_reference' => 'synthetic test qualification only',
    'authorized_by' => 'test fixture', 'authorized_at' => gmdate(DATE_ATOM), 'expires_at' => '2099-12-31T23:59:59+00:00',
    'scopes' => [['board_id' => 'let', 'subject_id' => 'english', 'capabilities' => ['REVIEW', 'SOURCE_REVIEW', 'TAXONOMY_RECONCILE']]],
];
$json->replace('academic-reviewer-authorizations', [$reviewerGrant]);
$questionTwoFindings = array_values(array_filter($json->all('question-audit-findings'), static fn(array $finding): bool => ($finding['question_key'] ?? '') === 'CANONICAL:999002' && ($finding['status'] ?? '') === 'OPEN'));
$reviewFinding = $questionTwoFindings[0] ?? null;
$assert(is_array($reviewFinding), 'A synthetic open finding was unavailable for reviewer-action coverage.');
$detailBeforeReviewerAssignment = $audit->questionDetail('999002', 'CANONICAL');
if (!is_array($detailBeforeReviewerAssignment)) throw new RuntimeException('Question Audit Center test failed: uncached question detail was unavailable.');
$audit->reviewAction('CANONICAL:999002', 'ASSIGN', $reviewerId, ['assigned_reviewer' => $reviewerId]);
$detailAfterReviewerAssignment = $audit->questionDetail('999002', 'CANONICAL');
$assert(($detailAfterReviewerAssignment['review_state']['assigned_reviewer'] ?? '') === $reviewerId, 'Question detail cache did not invalidate after reviewer assignment.');
$audit->reviewAction('CANONICAL:999002', 'NOTE', 'local-developer', ['reason' => 'Synthetic reviewer note for workflow coverage.']);
$audit->reviewAction('CANONICAL:999002', 'REQUEST_SOURCE', 'local-developer', []);
$sourceReview = $audit->reviewAction('CANONICAL:999002', 'VERIFY_SOURCE', $reviewerId, [
    'source_title' => 'Synthetic test-only source', 'document_id' => 'SYNTHETIC-NOT-A-REAL-CITATION',
    'source_section' => 'Synthetic section 1', 'source_edition' => 'Fixture edition 1',
    'verification_date' => gmdate('Y-m-d'), 'verification_outcome' => 'SUPPORTS',
    'source_evidence' => 'Synthetic test evidence used only to validate secure evidence persistence.',
    'remaining_uncertainty' => 'This synthetic record verifies workflow fields only.',
]);
$sourceAuditRecord = $json->find('question-audit-records', 'qar-' . hash('sha256', 'CANONICAL:999002'));
$assert(($sourceReview['source_status'] ?? '') === 'SOURCE_VERIFIED'
    && count($sourceReview['source_verifications'] ?? []) === 1
    && ($sourceAuditRecord['source_verification_status'] ?? '') === 'HUMAN_VERIFIED'
    && ($sourceAuditRecord['source_verification']['document_id'] ?? '') === 'SYNTHETIC-NOT-A-REAL-CITATION', 'Qualified source verification evidence was not persisted on the question record.');
$audit->reviewAction('CANONICAL:999002', 'DISMISS', $reviewerId, ['finding_id' => $reviewFinding['id'], 'reason' => 'Synthetic false-positive dismissal with documented fixture rationale.']);
$dismissed = $json->find('question-audit-findings', (string) $reviewFinding['id']);
$assert(($dismissed['status'] ?? '') === 'DISMISSED', 'A reviewer justification did not dismiss the selected finding.');
$audit->reviewAction('CANONICAL:999002', 'REOPEN', $reviewerId, ['finding_id' => $reviewFinding['id'], 'reason' => 'Synthetic reviewer found the dismissed cue needs another look.']);
$reopenedFinding = $json->find('question-audit-findings', (string) $reviewFinding['id']);
$assert(($reopenedFinding['status'] ?? '') === 'REOPENED', 'A dismissed finding could not be reopened with a recorded reason.');
$audit->reviewAction('CANONICAL:999002', 'RESOLVE', $reviewerId, ['finding_id' => $reviewFinding['id'], 'reason' => 'Synthetic fixture review has enough evidence to close this review cue.']);
$resolvedFinding = $json->find('question-audit-findings', (string) $reviewFinding['id']);
$reviewState = $json->find('question-audit-review-state', 'CANONICAL:999002');
$assert(($resolvedFinding['status'] ?? '') === 'RESOLVED'
    && ($reviewState['assigned_reviewer'] ?? '') === $reviewerId
    && ($reviewState['source_status'] ?? '') === 'SOURCE_VERIFIED'
    && count($reviewState['notes'] ?? []) === 1, 'Reviewer assignment, note, source request, or resolution history was not retained.');
$sourceRerun = $audit->startRun(['question_id' => '999002', 'source' => 'CANONICAL'], 'question', ['999002']);
while ($sourceRerun['status'] === 'RUNNING') $sourceRerun = $audit->processBatch(1);
$sourceAuditRecord = $json->find('question-audit-records', 'qar-' . hash('sha256', 'CANONICAL:999002'));
$assert(($sourceAuditRecord['source_verification_status'] ?? '') === 'HUMAN_VERIFIED'
    && ($sourceAuditRecord['source_verification']['content_fingerprint'] ?? '') === ($sourceAuditRecord['content_fingerprint'] ?? ''), 'An unchanged-content audit did not preserve fingerprint-bound source verification.');
$sourceVerifiedPage = $audit->questionsPage(['verification_state' => 'SOURCE_CHECK_COMPLETED', 'question_per_page' => 10]);
$sourceSummary = $audit->summary();
$assert($sourceVerifiedPage['total'] === 1 && $sourceSummary['source_checks_completed'] === 1
    && $sourceSummary['questions_requiring_source_verification'] === 294, 'Question-level source verification progress did not reconcile after the qualified source check.');
$audit->reviewAction('CANONICAL:999001', 'VERIFY_ACADEMICALLY', $reviewerId, [
    'reason' => 'Synthetic fixture verification records a bounded evidence-based academic decision for this test question.',
    'source_basis' => 'Synthetic test source, section 2, paragraph 3; no real academic conclusion is asserted.',
]);
$record = $json->find('question-audit-records', $recordId);
$assert(($record['academic_verification_status'] ?? '') === 'HUMAN_VERIFIED' && ($record['human_verification']['reviewer_id'] ?? '') === $reviewerId, 'Qualified human verification was not recorded with identity and evidence.');
$verifiedRun = $audit->startRun(['question_id' => '999001', 'source' => 'CANONICAL'], 'question', ['999001']);
$verifiedRun = $audit->processBatch(1);
while ($verifiedRun['status'] === 'RUNNING') $verifiedRun = $audit->processBatch(1);
$record = $json->find('question-audit-records', $recordId);
$assert(($record['academic_verification_status'] ?? '') === 'HUMAN_VERIFIED', 'An unchanged-content rerun erased verified human history.');

$changed = $json->find('questions', '999001');
$changed['question'] .= ' Choose the narrowest conclusion.';
$json->update('questions', '999001', $changed);
$incremental = $audit = new \App\Services\Question\QuestionAuditService($json, $fixture);
$incremental = $audit->startRun([], 'changed');
$assert($incremental['total'] === 1, 'Changed-only audit did not isolate the changed question.');
while ($incremental['status'] === 'RUNNING') $incremental = $audit->processBatch(1);
$record = $json->find('question-audit-records', $recordId);
$assert(($record['academic_verification_status'] ?? '') === 'QUALIFIED_REVIEW_REQUIRED' && empty($record['human_verified']), 'A content change retained a verification bound to the previous fingerprint.');
$reopened = array_values(array_filter($json->all('question-audit-findings'), static fn(array $finding): bool => ($finding['question_key'] ?? '') === 'CANONICAL:999001' && ($finding['code'] ?? '') === 'QUALIFIED_CONTENT_REVIEW'));
$assert($reopened === [], 'A generic academic-status finding reappeared after the question-level obligation migration.');

$subjectScoped = $audit->startRun(['subject' => 'english'], 'subject');
$subjectItems = array_values(array_filter($json->all('question-audit-run-items'), static fn(array $item): bool => ($item['run_id'] ?? '') === ($subjectScoped['run_id'] ?? '')));
$assert($subjectScoped['total'] > 0 && count(array_filter($subjectItems, static fn(array $item): bool => ($item['subject_id'] ?? '') !== 'english')) === 0, 'Subject-specific scope included another subject.');
while ($subjectScoped['status'] === 'RUNNING') $subjectScoped = $audit->processBatch(250);
$assert($subjectScoped['status'] === 'COMPLETED', 'Subject-specific audit did not complete and reconcile.');

$scoped = $audit->startRun(['board' => 'architecture'], 'board');
$scopedItems = array_values(array_filter($json->all('question-audit-run-items'), static fn(array $item): bool => ($item['run_id'] ?? '') === ($scoped['run_id'] ?? '')));
$assert($scoped['total'] > 0 && count(array_filter($scopedItems, static fn(array $item): bool => ($item['board_id'] ?? '') !== 'architecture')) === 0, 'Board-specific scope included another board.');
$firstChunk = $audit->processBatch(2);
$resumedAudit = new \App\Services\Question\QuestionAuditService($json, $fixture);
while ($firstChunk['status'] === 'RUNNING') $firstChunk = $resumedAudit->processBatch(250);
$assert($firstChunk['status'] === 'COMPLETED', 'An interrupted run could not resume from its saved checkpoint.');

$cancelRun = $audit->startRun(['question_id' => '999001', 'source' => 'CANONICAL'], 'question', ['999001']);
$cancelProgress = $audit->processBatch(1);
$assert($cancelProgress['status'] === 'RUNNING' && $cancelProgress['processed'] === 1, 'The cancellation fixture did not reach a persisted checkpoint.');
$cancelled = $audit->cancelRun();
$assert($cancelled['status'] === 'CANCELLED' && $cancelled['progress_percent'] < 100 && $cancelled['cancelled_at'] !== null, 'Cancellation did not retain an incomplete checkpoint.');
$assert(($audit->summary()['active_run']['status'] ?? '') === 'CANCELLED', 'The dashboard did not expose the cancelled run for resumption.');
$expectFailure(fn() => $audit->startRun(['board' => 'architecture'], 'board'), 'AUDIT_RUN_ALREADY_ACTIVE', 'replacing a cancelled checkpoint');
$resumed = (new \App\Services\Question\QuestionAuditService($json, $fixture))->processBatch(1);
$assert($resumed['status'] === 'RUNNING' && $resumed['processed'] === 1 && $resumed['resume_count'] === 1, 'A cancelled audit could not resume from its saved checkpoint.');
while ($resumed['status'] === 'RUNNING') $resumed = $audit->processBatch(1);
$assert($resumed['status'] === 'COMPLETED' && $resumed['processed'] === 1 && $resumed['duplicate_processed'] === 1, 'A resumed cancelled audit did not finish and reconcile.');

$legacyActiveRun = $audit->startRun(['question_id' => '999003', 'source' => 'CANONICAL'], 'question', ['999003']);
$legacyActiveRecord = $json->find('question-audit-runs', 'current');
$legacyActiveRecord['audit_version'] = '0.9.0';
$json->update('question-audit-runs', 'current', $legacyActiveRecord);
$assert(($audit->summary()['active_run']['rule_version_mismatch'] ?? false) === true, 'The dashboard did not identify an active checkpoint from a different audit rule version.');
$expectFailure(fn() => $audit->processBatch(1), 'AUDIT_RUN_RULE_VERSION_CHANGED_RESTART_REQUIRED', 'resuming a checkpoint with stale audit rules');
$replacementRun = $audit->startRun(['question_id' => '999002', 'source' => 'CANONICAL'], 'question', ['999002']);
$supersededHistory = $json->find('question-audit-runs', (string) $legacyActiveRun['run_id']);
$assert(($supersededHistory['status'] ?? '') === 'SUPERSEDED_RULE_VERSION_CHANGED'
    && empty($supersededHistory['completed_at'])
    && ($supersededHistory['superseded_by'] ?? '') === ($replacementRun['run_id'] ?? ''), 'An obsolete active run was not retained as an incomplete, explicitly superseded history record.');
while ($replacementRun['status'] === 'RUNNING') $replacementRun = $audit->processBatch(1);
$assert($replacementRun['status'] === 'COMPLETED', 'A new-rule audit could not start after archiving an incompatible checkpoint.');

$correctionService = new \App\Services\Question\QuestionAuditService($json, $fixture);
$original = $json->find('questions', '999001');
$correction = $correctionService->createCorrectionProposal('999001', $reviewerId, [
    'stem' => 'TEST ONLY: Which evidence supports the limited conclusion?', 'choices' => [$a, $b, $c, $d],
    'answer' => $a, 'explanation' => 'TEST ONLY: The reported evidence supports this limited inference.',
    'subject_id' => 'english', 'topic_id' => 'english-inference', 'source_ids' => ['purdue-owl-writing'],
    'reason' => 'Synthetic proposal exercises the existing academic review gates without changing real content.',
]);
$assert(($json->find('questions', '999001')['question'] ?? '') === ($original['question'] ?? ''), 'Creating a correction proposal changed the canonical question.');
$assert(array_filter(\App\Services\Question\AcademicReviewProposalService::all(), static fn(array $proposal): bool => ($proposal['id'] ?? '') === ($correction['id'] ?? '')) !== [], 'The existing Academic Review Workbench cannot find the correction proposal.');
$workflow = new \App\Services\Question\AcademicReviewWorkflowService($json, \App\Services\Question\AcademicReviewProposalService::all(), new \App\Services\Question\AcademicReviewerAuthorizationService($json), $fixture);
$correctionVersion = $workflow->version((string) $correction['id']);
$workflow->assign((string) $correction['id'], $reviewerId, $correctionVersion);
$workflow->startReview((string) $correction['id'], $reviewerId, $correctionVersion);
$preflight = $workflow->importPreflight((string) $correction['id'], 'account-unprivileged');
$assert(($preflight['eligible'] ?? true) === false
    && in_array('IMPORT_AUTHORIZATION_REQUIRED', (array) ($preflight['blocked'] ?? []), true)
    && in_array('SOURCE_REVIEW_REQUIRED:purdue-owl-writing', (array) ($preflight['blocked'] ?? []), true), 'Correction import bypassed independent source or importer authorization gates.');
$reviewedSource = [
    'proposal_version' => $correctionVersion, 'status' => 'ITEM_LEVEL_CLAIM_SUPPORTED',
    'source_identity_verified' => true, 'source_content_examined' => true, 'source_currentness_confirmed' => true,
    'url_reachability' => 'NOT_CHECKED', 'source_locator' => 'TEST FIXTURE ONLY: synthetic correction-review locator',
    'source_scope' => 'english-inference-evidence',
    'rationale' => 'Synthetic fixture-only source review exercises the correction approval gate.',
    'limitations' => 'TEST FIXTURE ONLY; this is not source verification for a real question.',
];
$workflow->reviewSource((string) $correction['id'], 'purdue-owl-writing', $reviewerId, $reviewedSource);
$workflow->reconcileTaxonomy((string) $correction['id'], $reviewerId, $correctionVersion, [
    'board_id' => 'let', 'subject_id' => 'english', 'domain_id' => 'english-reading-comprehension',
    'topic_id' => 'english-inference', 'concept_id' => 'english-inference-evidence',
], 'Synthetic fixture mapping uses an existing LET English taxonomy entry.');
$approvalConfirmations = array_fill_keys([
    'conflict_of_interest_acknowledged', 'question_accuracy', 'correct_answer', 'explanation_correctness',
    'exam_relevance', 'subject_classification', 'adequate_source_support', 'source_currentness',
    'regulatory_scope_currentness',
], true);
$workflow->decide((string) $correction['id'], $reviewerId, [
    'proposal_version' => $correctionVersion, 'decision' => 'APPROVE',
    'rationale' => 'Synthetic fixture-only academic decision exercises the correction approval gate.',
    'confirmations' => $approvalConfirmations,
]);
$postApprovalBlocked = $workflow->importPreflight((string) $correction['id'], $reviewerId);
$assert(($postApprovalBlocked['eligible'] ?? true) === false
    && in_array('IMPORT_AUTHORIZATION_REQUIRED', (array) ($postApprovalBlocked['blocked'] ?? []), true)
    && ($json->find('questions', '999001')['question'] ?? '') === ($original['question'] ?? ''), 'An academic approval applied a correction or bypassed the independent importer gate.');
$importerId = 'account-' . bin2hex(random_bytes(16));
$grants = $json->all('academic-reviewer-authorizations');
$grants[] = [
    'id' => 'audit-test-importer-grant', 'account_id' => $importerId, 'authorization_status' => 'ACTIVE',
    'qualification_type' => 'IMPORTER', 'qualification_reference' => 'synthetic importer test fixture',
    'authorized_by' => 'test fixture', 'authorized_at' => gmdate(DATE_ATOM), 'expires_at' => '2099-12-31T23:59:59+00:00',
    'scopes' => [['board_id' => 'let', 'subject_id' => 'english', 'capabilities' => ['IMPORT']]],
];
$json->replace('academic-reviewer-authorizations', $grants);
$eligibleCorrection = $workflow->importPreflight((string) $correction['id'], $importerId);
$assert(($eligibleCorrection['eligible'] ?? false) === true, 'A fully reviewed synthetic correction did not pass its separate importer preflight: ' . implode(',', (array) ($eligibleCorrection['blocked'] ?? [])));
$journalId = 'academic-import-' . hash('sha256', (string) $correction['id']);
$faultingCorrectionWorkflow = new \App\Services\Question\AcademicReviewWorkflowService(
    $json, \App\Services\Question\AcademicReviewProposalService::all(), new \App\Services\Question\AcademicReviewerAuthorizationService($json), $fixture,
    static function (string $stage): void { if ($stage === 'after_study_link') throw new RuntimeException('INJECTED_CORRECTION_ROLLBACK'); }
);
$expectFailure(fn() => $faultingCorrectionWorkflow->import((string) $correction['id'], $importerId, $correctionVersion, $eligibleCorrection['preview_token'], true), 'INJECTED_CORRECTION_ROLLBACK', 'synthetic correction import rollback');
$rolledBackJournal = $json->find('academic-import-journal', $journalId);
$assert(($rolledBackJournal['state'] ?? '') === 'ROLLED_BACK'
    && ($rolledBackJournal['original_question_snapshot']['question'] ?? '') === ($original['question'] ?? '')
    && ($json->find('questions', '999001')['question'] ?? '') === ($original['question'] ?? ''), 'An interrupted synthetic correction did not preserve its rollback snapshot and original canonical content.');
$eligibleCorrection = $workflow->importPreflight((string) $correction['id'], $importerId);
$appliedCorrection = $workflow->import((string) $correction['id'], $importerId, $correctionVersion, $eligibleCorrection['preview_token'], true);
$correctedQuestion = $json->find('questions', '999001');
$appliedHistory = array_values(array_filter((array) ($correctedQuestion['academic_corrections'] ?? []), static fn(array $entry): bool => ($entry['proposal_id'] ?? '') === ($correction['id'] ?? '')));
$assert(($appliedCorrection['status'] ?? '') === 'IMPORTED'
    && ($correctedQuestion['question'] ?? '') === 'TEST ONLY: Which evidence supports the limited conclusion?'
    && ($appliedHistory[0]['prior_question_snapshot']['question'] ?? '') === ($original['question'] ?? '')
    && ($appliedHistory[0]['applied_by'] ?? '') === $importerId, 'A separately authorized synthetic correction did not retain its before-and-after approval history.');

$sqlitePath = $fixture . '/runtime/question-audit.sqlite';
@mkdir(dirname($sqlitePath), 0700, true);
$pdo = new PDO('sqlite:' . $sqlitePath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
(new \App\Database\MigrationRunner($root . '/database/migrations'))->migrate($pdo);
$sqlite = new \App\Storage\SqliteStorage($pdo);
$router = new \App\Storage\StorageRouter($json, [
    'question-audit-runs' => $sqlite, 'question-audit-run-items' => $sqlite,
    'question-audit-records' => $sqlite, 'question-audit-findings' => $sqlite,
    'question-audit-review-state' => $sqlite,
]);
$sqliteAudit = new \App\Services\Question\QuestionAuditService($router, $fixture);
$sqliteRun = $sqliteAudit->startRun(['question_id' => '999002', 'source' => 'CANONICAL'], 'question', ['999002']);
while ($sqliteRun['status'] === 'RUNNING') $sqliteRun = $sqliteAudit->processBatch(1);
$assert(count($sqlite->all('question-audit-records')) === 1 && $json->all('question-audit-records') !== [], 'SQLite persistence did not write audit records independently from the JSON runtime.');
$assert($sqliteRun['status'] === 'COMPLETED', 'SQLite-backed question audit did not complete.');

// Simulate a malformed legacy JSON source that bypasses the storage API's
// duplicate-primary-key guard. This fixture runs last so no later write
// normalizes or rewrites the deliberately malformed question list.
$questionsPath = $fixture . '/questions.json';
$malformedQuestions = json_decode((string) file_get_contents($questionsPath), true, 512, JSON_THROW_ON_ERROR);
$malformedQuestions[] = $duplicateIdTwo;
file_put_contents($questionsPath, json_encode($malformedQuestions, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");
$duplicateIdAudit = new \App\Services\Question\QuestionAuditService($json, $fixture);
$duplicateIdRun = $duplicateIdAudit->startRun([], 'all');
while ($duplicateIdRun['status'] === 'RUNNING') $duplicateIdRun = $duplicateIdAudit->processBatch(250);
$duplicateIdFindings = array_values(array_filter($json->all('question-audit-findings'), static fn(array $finding): bool => ($finding['question_id'] ?? '') === '999006' && ($finding['code'] ?? '') === 'DUPLICATE_QUESTION_ID'));
$assert($duplicateIdRun['status'] === 'COMPLETED' && count($duplicateIdFindings) === 2, 'Duplicate canonical question IDs were not reported against both records in a malformed legacy source.');

echo "[PASS] full synthetic inventory, state coverage, duplicate and structural findings, normalized answer equivalence, numerical checks, no-repeat persistence, changed-only audit, resume, question detail, pagination/export, scoped human verification, correction proposal integration, and JSON/SQLite persistence.\n";
