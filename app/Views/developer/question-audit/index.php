<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) (is_scalar($value) ? $value : ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$summary = is_array($summary ?? null) ? $summary : [];
$loadError = (string) ($loadError ?? $summary['inventory_error'] ?? '');
$catalog = is_array($catalog ?? null) ? $catalog : ['boards' => [], 'subjects' => [], 'topics' => []];
$page = is_array($page ?? null) ? $page : ['items' => [], 'total' => 0, 'page' => 1, 'pages' => 1, 'filters' => []];
$questionList = is_array($questionList ?? null) ? $questionList : null;
$filters = is_array($page['filters'] ?? null) ? $page['filters'] : [];
$severityCounts = is_array($summary['severity_counts'] ?? null) ? $summary['severity_counts'] : [];
$states = is_array($summary['question_states'] ?? null) ? $summary['question_states'] : [];
$workflowStates = is_array($summary['proposal_workflow_states'] ?? null) ? $summary['proposal_workflow_states'] : [];
$findingClasses = is_array($summary['finding_classification_counts'] ?? null) ? $summary['finding_classification_counts'] : [];
$academicProgress = is_array($summary['academic_investigation_progress'] ?? null) ? $summary['academic_investigation_progress'] : [];
$metrics = [
    'Canonical questions' => [(int) ($summary['canonical_questions'] ?? 0), '', ''],
    'Auditable records' => [(int) ($summary['total_auditable_records'] ?? 0), '', ''],
    'Audited' => [(int) ($summary['audited_questions'] ?? 0), '', ''],
    'Audit coverage' => [(float) ($summary['coverage_percent'] ?? 0), '%', ''],
    'Total findings' => [(int) ($summary['total_findings'] ?? 0), '', ''],
    'Unique affected questions' => [(int) ($summary['unique_affected_questions'] ?? 0), '', ''],
    'Confirmed defect findings' => [(int) ($findingClasses['AUTOMATED_CONFIRMED_DEFECT'] ?? 0), '', 'FINDING:AUTOMATED_CONFIRMED_DEFECT'],
    'Heuristic review cues' => [(int) ($findingClasses['HEURISTIC_REVIEW_CUE'] ?? 0), '', 'FINDING:HEURISTIC_REVIEW_CUE'],
    'Source verification findings' => [(int) ($findingClasses['SOURCE_VERIFICATION_REQUIRED'] ?? 0), '', 'FINDING:SOURCE_VERIFICATION_REQUIRED'],
    'Qualified review findings' => [(int) ($findingClasses['QUALIFIED_REVIEW_REQUIRED'] ?? 0), '', 'FINDING:QUALIFIED_REVIEW_REQUIRED'],
    'Questions with confirmed defects' => [(int) ($summary['questions_with_confirmed_defects'] ?? 0), '', 'QUESTION:AUTOMATED_CONFIRMED_DEFECT'],
    'Questions with heuristic cues' => [(int) ($summary['questions_with_heuristic_cues'] ?? 0), '', 'QUESTION:HEURISTIC_REVIEW_CUE'],
    'Questions requiring qualified review' => [(int) ($summary['questions_requiring_human_review'] ?? 0), '', 'QUESTION:QUALIFIED_REVIEW_REQUIRED'],
    'Questions requiring source verification' => [(int) ($summary['questions_requiring_source_verification'] ?? 0), '', 'QUESTION:SOURCE_VERIFICATION_REQUIRED'],
    'Source checks completed' => [(int) ($summary['source_checks_completed'] ?? 0), '', 'QUESTION:SOURCE_CHECK_COMPLETED'],
    'No automated finding' => [(int) ($summary['questions_without_automated_findings'] ?? 0), '', 'QUESTION:NO_AUTOMATED_FINDING'],
    'Human verified questions' => [(int) ($summary['human_verified_questions'] ?? 0), '', 'QUESTION:HUMAN_VERIFIED'],
    'Questions with investigation evidence' => [(int) ($academicProgress['unique_questions_inspected'] ?? 0), '', 'QUESTION:ACADEMIC_INVESTIGATION_RECORDED'],
    'Independently calculated questions' => [(int) ($academicProgress['questions_independently_calculated'] ?? 0), '', ''],
    'Question-specific source checks recorded' => [(int) ($academicProgress['question_specific_source_checks'] ?? 0), '', ''],
    'Pending academic proposals' => [(int) ($summary['pending_academic_proposals'] ?? 0), '', ''],
    'Proposal revisions' => [(int) ($summary['total_proposal_revisions'] ?? 0), '', ''],
    'Pending correction proposals' => [(int) ($summary['pending_correction_proposals'] ?? 0), '', ''],
    'Resolved findings' => [(int) ($summary['resolved_findings'] ?? 0), '', ''],
    'Reopened findings' => [(int) ($summary['reopened_findings'] ?? 0), '', ''],
    'Stale audit results' => [(int) ($summary['stale_questions'] ?? 0), '', ''],
];
$activeRun = is_array($summary['active_run'] ?? null) ? $summary['active_run'] : null;
$runIsRunning = ($activeRun['status'] ?? '') === 'RUNNING';
$runIsCancelled = ($activeRun['status'] ?? '') === 'CANCELLED';
$runRuleMismatch = !empty($activeRun['rule_version_mismatch']);
$queryForPage = static function (int $number) use ($filters, $page): string {
    $query = $filters + ['sort' => $page['sort'] ?? 'PRIORITY', 'per_page' => $page['per_page'] ?? 25];
    $query['page'] = $number;
    return '/question-audit?' . http_build_query(array_filter($query, static fn(mixed $value): bool => is_scalar($value) && (string) $value !== '')) . '#findings';
};
$returnUrl = '/question-audit?' . http_build_query(array_filter($filters + ['page' => $page['page'] ?? 1, 'sort' => $page['sort'] ?? 'PRIORITY'], static fn(mixed $value): bool => is_scalar($value) && (string) $value !== ''));
$questionFilters = is_array($questionList['filters'] ?? null) ? $questionList['filters'] : [];
$questionQuery = ['question_list' => 1, 'verification_state' => $questionFilters['verification_state'] ?? ''];
foreach (['board' => 'question_board', 'subject' => 'question_subject', 'approval_state' => 'question_approval_state', 'question_id' => 'question_id', 'search' => 'question_search'] as $key => $queryKey) if (($questionFilters[$key] ?? '') !== '') $questionQuery[$queryKey] = $questionFilters[$key];
$questionPageUrl = static function (int $number) use ($questionQuery, $questionList): string {
    return '/question-audit?' . http_build_query($questionQuery + ['question_page' => $number, 'question_per_page' => $questionList['per_page'] ?? 50]) . '#question-inventory';
};
?>
<link rel="stylesheet" href="/assets/css/question-audit.css">
<section class="page-header audit-header">
    <div><p class="eyebrow">Developer Dashboard · academic quality</p><h1>Question Audit Center</h1><p>Run bounded checks, inspect evidence, and route unresolved work through the existing academic review workflow.</p></div>
    <div class="audit-header-actions"><span class="audit-version">Audit rules <?= $escape($summary['audit_version'] ?? \App\Services\Question\QuestionAuditService::RULE_VERSION) ?></span><a class="button button-outline" href="/question-audit/export?format=csv">Export all findings CSV</a><a class="button button-outline" href="/question-audit/export?format=json">Export JSON</a></div>
</section>
<section class="audit-callout" role="note"><strong>Automated screening is not academic approval.</strong> Confirmed technical defects, heuristic cues, source checks, and qualified human review stay separate. No factual answer is rewritten or approved by an audit run.</section>
<?php if (!empty($loadError)): ?><div class="audit-error" role="alert">Audit data could not be loaded: <?= $escape($loadError) ?>. Check the private storage configuration and try again.</div><?php endif; ?>

<section class="audit-metrics" aria-label="Question audit summary">
    <?php foreach ($metrics as $label => [$value, $suffix, $classification]): ?>
        <article class="audit-metric"><span><?php if (str_starts_with($classification, 'FINDING:')): ?><a href="/question-audit?<?= $escape(http_build_query(['classification' => substr($classification, 8), 'queue' => 'ALL', 'status' => 'ALL'])) ?>#findings"><?= $escape($label) ?></a><?php elseif (str_starts_with($classification, 'QUESTION:')): ?><a href="/question-audit?<?= $escape(http_build_query(['question_list' => 1, 'verification_state' => substr($classification, 9)])) ?>#question-inventory"><?= $escape($label) ?></a><?php else: ?><?= $escape($label) ?><?php endif; ?></span><strong><?= number_format((float) $value, $label === 'Audit coverage' ? 2 : 0) ?><?= $suffix ?></strong></article>
    <?php endforeach; ?>
</section>
<section class="audit-meta card" aria-label="Audit status details">
    <div><span>Last successful audit</span><strong><?= $escape($summary['last_successful_audit'] ?? '') ?: 'Not run yet' ?></strong></div>
    <div><span>Audit version</span><strong><?= $escape($summary['audit_version'] ?? '') ?></strong></div>
    <div><span>Audit storage</span><strong><?= number_format((int) ($summary['audit_storage_bytes'] ?? 0)) ?> bytes</strong></div>
    <div><span>Question states</span><strong>Explicitly approved <?= (int) ($states['APPROVED'] ?? 0) ?> · Active canonical <?= (int) ($states['ACTIVE'] ?? 0) ?> · Drafts <?= (int) ($states['DRAFT'] ?? 0) ?> · Pending proposals <?= (int) ($states['PENDING_PROPOSAL'] ?? 0) ?> · Quarantined <?= (int) ($states['QUARANTINED'] ?? 0) ?> · Disabled <?= (int) ($states['DISABLED'] ?? 0) ?> · Other <?= (int) ($states['OTHER'] ?? 0) ?></strong></div>
    <div><span>Rule registry</span><strong><?= (int) ($summary['audit_rule_count'] ?? 0) ?> rules · <?= number_format((int) ($summary['audit_storage_bytes'] ?? 0)) ?> audit bytes</strong></div>
    <div><span>Proposal workflow</span><strong><?php $workflowIndex = 0; foreach ($workflowStates as $state => $count): ?><?= $workflowIndex++ > 0 ? ' · ' : '' ?><?= $escape($state) ?> <?= (int) $count ?><?php endforeach; ?></strong></div>
    <p>Canonical items marked <code>active</code> remain counted as production content, not as human-verified academic approvals. Current explicit human-verification count: <?= (int) ($summary['human_verified_questions'] ?? 0) ?>.</p>
</section>

<section class="card audit-board-section" aria-labelledby="audit-board-heading">
    <div class="audit-section-heading"><div><h2 id="audit-board-heading">All examination boards</h2><p>Open a board's filtered findings list directly.</p></div><span><?= count($summary['boards'] ?? []) ?> board codes</span></div>
    <div class="audit-board-grid">
        <?php foreach ((array) ($summary['boards'] ?? []) as $board): $classifications = (array) ($board['active_classifications'] ?? []); $staleClassifications = (array) ($board['stale_classifications'] ?? []); ?>
            <?php $boardUrl = '/question-audit?' . http_build_query(['board' => (string) ($board['id'] ?? ''), 'status' => 'OPEN']) . '#findings'; ?>
            <a class="audit-board-card" href="<?= $escape($boardUrl) ?>"><strong><?= $escape($board['label'] ?? $board['id'] ?? '') ?></strong><span><?= number_format((int) ($board['total'] ?? 0)) ?> questions · <?= number_format((int) ($board['audited'] ?? 0)) ?> audited</span><small><?= (int) ($board['findings'] ?? 0) ?> open / <?= (int) ($board['total_findings'] ?? 0) ?> total findings · <?= (int) ($board['unique_affected'] ?? 0) ?> affected</small><small>Current open: confirmed <?= (int) ($classifications['AUTOMATED_CONFIRMED_DEFECT'] ?? 0) ?> · heuristic <?= (int) ($classifications['HEURISTIC_REVIEW_CUE'] ?? 0) ?> · source tasks <?= (int) ($classifications['SOURCE_VERIFICATION_REQUIRED'] ?? 0) ?> · qualified <?= (int) ($classifications['QUALIFIED_REVIEW_REQUIRED'] ?? 0) ?></small><small>Academic progress: <?= (int) ($board['investigated_questions'] ?? 0) ?> inspected · <?= (int) ($board['calculated_questions'] ?? 0) ?> calculated · <?= (int) ($board['source_checked_questions'] ?? 0) ?> source checked · <?= (int) ($board['duplicate_groups_reviewed'] ?? 0) ?> groups reviewed · <?= (int) ($board['potential_excess_copies'] ?? 0) ?> potential excess copies</small><small>Stale history: <?= array_sum($staleClassifications) ?> findings, <?= (int) ($staleClassifications['AUTOMATED_CONFIRMED_DEFECT'] ?? 0) ?> confirmed-class flags · source checks completed <?= (int) ($board['source_verified'] ?? 0) ?></small></a>
        <?php endforeach; ?>
    </div>
</section>

<section class="card audit-subject-section" aria-labelledby="academic-progress-heading"><details><summary id="academic-progress-heading">Academic investigation progress by subject</summary>
    <p>Investigation evidence is separate from automation, qualified human verification, and correction approval. The counts below use unique questions, while evidence-record count may be larger.</p>
    <p><?= (int) ($academicProgress['unique_questions_inspected'] ?? 0) ?> unique questions inspected · <?= (int) ($academicProgress['new_questions_inspected_this_batch'] ?? 0) ?> added in Batch 781 · <?= (int) ($academicProgress['questions_independently_calculated'] ?? 0) ?> independently calculated · <?= (int) ($academicProgress['question_specific_source_checks'] ?? 0) ?> source checked · <?= (int) ($academicProgress['questions_supported_by_evidence'] ?? 0) ?> supported · <?= (int) ($academicProgress['questions_contradicted_by_evidence'] ?? 0) ?> contradicted or internally inconsistent · <?= (int) ($academicProgress['questions_with_unresolved_ambiguity'] ?? 0) ?> with unresolved ambiguity · <?= (int) ($academicProgress['duplicate_groups_reviewed'] ?? 0) ?> duplicate groups reviewed across <?= (int) ($academicProgress['duplicate_questions_reviewed'] ?? 0) ?> question records · <?= (int) ($academicProgress['potential_excess_copies'] ?? 0) ?> potential excess copies pending qualified and learner-history review · <?= (int) ($academicProgress['evidence_records'] ?? 0) ?> evidence records</p>
    <div class="audit-table-wrap"><table class="audit-table"><thead><tr><th scope="col">Board</th><th scope="col">Subject</th><th scope="col">Inspected</th><th scope="col">Calculated</th><th scope="col">Source checks</th><th scope="col">Supported</th><th scope="col">Contradicted</th><th scope="col">Ambiguous</th><th scope="col">Duplicate groups</th><th scope="col">Potential excess copies</th></tr></thead><tbody>
        <?php foreach ((array) ($academicProgress['by_subject'] ?? []) as $subject): if ((int) ($subject['investigated_questions'] ?? 0) === 0) continue; $reviewUrl = '/question-audit?' . http_build_query(['question_list' => 1, 'verification_state' => 'ACADEMIC_INVESTIGATION_RECORDED', 'question_board' => (string) ($subject['board_id'] ?? ''), 'question_subject' => (string) ($subject['subject_id'] ?? '')]) . '#question-inventory'; ?>
            <tr><td data-label="Board"><?= $escape($subject['board_id'] ?? '') ?></td><td data-label="Subject"><a href="<?= $escape($reviewUrl) ?>"><?= $escape($subject['subject_id'] ?? '') ?></a></td><td data-label="Inspected"><?= (int) ($subject['investigated_questions'] ?? 0) ?></td><td data-label="Calculated"><?= (int) ($subject['calculated_questions'] ?? 0) ?></td><td data-label="Source checks"><?= (int) ($subject['source_checked_questions'] ?? 0) ?></td><td data-label="Supported"><?= (int) ($subject['evidence_supported_questions'] ?? 0) ?></td><td data-label="Contradicted"><?= (int) ($subject['evidence_contradicted_questions'] ?? 0) ?></td><td data-label="Ambiguous"><?= (int) ($subject['ambiguous_questions'] ?? 0) ?></td><td data-label="Duplicate groups"><?= (int) ($subject['duplicate_groups_reviewed'] ?? 0) ?></td><td data-label="Potential excess copies"><?= (int) ($subject['potential_excess_copies'] ?? 0) ?></td></tr>
        <?php endforeach; ?>
    </tbody></table></div>
    <p>Pending correction proposals: <?= (int) ($summary['pending_correction_proposals'] ?? 0) ?> · Approved corrections: <?= (int) ($summary['approved_corrections'] ?? 0) ?> · Human-verified questions: <?= (int) ($summary['human_verified_questions'] ?? 0) ?>.</p>
</details></section>

<section class="card audit-subject-section" aria-labelledby="audit-subject-heading">
    <details>
        <summary id="audit-subject-heading">Subject breakdown (<?= count((array) ($summary['subject_breakdown'] ?? [])) ?> board and subject pairs)</summary>
        <p>Counts are derived from the current inventory and persisted findings. Subject links open the matching findings list.</p>
        <div class="audit-table-wrap"><table class="audit-table"><thead><tr><th scope="col">Board</th><th scope="col">Subject</th><th scope="col">Questions</th><th scope="col">Audited</th><th scope="col">Affected</th><th scope="col">Open findings</th><th scope="col">Finding classes</th></tr></thead><tbody>
            <?php foreach ((array) ($summary['subject_breakdown'] ?? []) as $subject): $subjectUrl = '/question-audit?' . http_build_query(['board' => (string) ($subject['board_id'] ?? ''), 'subject' => (string) ($subject['subject_id'] ?? '')]) . '#findings'; $classes = (array) ($subject['active_classifications'] ?? []); $staleClasses = (array) ($subject['stale_classifications'] ?? []); ?>
                <tr><td data-label="Board"><?= $escape($subject['board_id'] ?? '') ?></td><td data-label="Subject"><a href="<?= $escape($subjectUrl) ?>"><?= $escape($subject['subject_id'] ?? '') ?></a></td><td data-label="Questions"><?= (int) ($subject['total'] ?? 0) ?></td><td data-label="Audited"><?= (int) ($subject['audited'] ?? 0) ?></td><td data-label="Affected"><?= (int) ($subject['unique_affected'] ?? 0) ?></td><td data-label="Open findings"><?= (int) ($subject['open_findings'] ?? 0) ?></td><td data-label="Finding classes"><small>Current open: confirmed <?= (int) ($classes['AUTOMATED_CONFIRMED_DEFECT'] ?? 0) ?> · heuristic <?= (int) ($classes['HEURISTIC_REVIEW_CUE'] ?? 0) ?> · source tasks <?= (int) ($classes['SOURCE_VERIFICATION_REQUIRED'] ?? 0) ?> · qualified <?= (int) ($classes['QUALIFIED_REVIEW_REQUIRED'] ?? 0) ?> · source checks completed <?= (int) ($subject['questions_source_verified'] ?? 0) ?></small><br><small>Stale history: <?= array_sum($staleClasses) ?> findings, <?= (int) ($staleClasses['AUTOMATED_CONFIRMED_DEFECT'] ?? 0) ?> confirmed-class flags</small></td></tr>
            <?php endforeach; ?>
        </tbody></table></div>
    </details>
</section>

<?php if ($questionList !== null): ?>
<section id="question-inventory" class="card audit-question-list" aria-labelledby="question-inventory-heading">
    <div class="audit-section-heading"><div><h2 id="question-inventory-heading">Question inventory review list</h2><p><?= number_format((int) ($questionList['total'] ?? 0)) ?> matching questions · page <?= (int) ($questionList['page'] ?? 1) ?> of <?= (int) ($questionList['pages'] ?? 1) ?></p></div><a class="button button-outline" href="/question-audit#findings">Return to findings</a></div>
    <form class="audit-filter-form" method="get" action="/question-audit#question-inventory">
        <input type="hidden" name="question_list" value="1">
        <label>Verification state<select name="verification_state"><option value="">All states</option><?php foreach (['AUTOMATED_CONFIRMED_DEFECT','HEURISTIC_REVIEW_CUE','SOURCE_VERIFICATION_REQUIRED','SOURCE_CHECK_COMPLETED','QUALIFIED_REVIEW_REQUIRED','HUMAN_VERIFIED','ACADEMIC_INVESTIGATION_RECORDED','NO_AUTOMATED_FINDING','NOT_AUDITED','STALE'] as $value): ?><option value="<?= $value ?>"<?= ($questionFilters['verification_state'] ?? '') === $value ? ' selected' : '' ?>><?= $escape($value) ?></option><?php endforeach; ?></select></label>
        <label>Board<select name="question_board"><option value="">All boards</option><?php foreach ((array) ($catalog['boards'] ?? []) as $id => $label): ?><option value="<?= $escape($id) ?>"<?= ($questionFilters['board'] ?? '') === $id ? ' selected' : '' ?>><?= $escape($label) ?></option><?php endforeach; ?></select></label>
        <label>Subject<select name="question_subject"><option value="">All subjects</option><?php foreach ((array) ($catalog['subjects'] ?? []) as $subject): ?><option value="<?= $escape($subject) ?>"<?= ($questionFilters['subject'] ?? '') === $subject ? ' selected' : '' ?>><?= $escape($subject) ?></option><?php endforeach; ?></select></label>
        <label>Question state<select name="question_approval_state"><option value="">All states</option><?php foreach (['APPROVED','ACTIVE','DRAFT','PENDING_PROPOSAL','QUARANTINED','DISABLED','OTHER'] as $value): ?><option value="<?= $value ?>"<?= ($questionFilters['approval_state'] ?? '') === $value ? ' selected' : '' ?>><?= $value ?></option><?php endforeach; ?></select></label>
        <label>Question ID<input type="search" name="question_id" value="<?= $escape($questionFilters['question_id'] ?? '') ?>"></label>
        <label>Search board, subject, topic, or ID<input type="search" name="question_search" value="<?= $escape($questionFilters['search'] ?? '') ?>"></label>
        <button class="button" type="submit">Filter questions</button>
    </form>
    <?php if (($questionList['items'] ?? []) === []): ?><div class="audit-empty-state"><strong>No questions match this inventory filter.</strong><p>Try a different verification state or question state.</p></div><?php else: ?>
        <?php $questionReturn = '/question-audit?' . http_build_query($questionQuery + ['question_page' => $questionList['page'] ?? 1, 'question_per_page' => $questionList['per_page'] ?? 50]) . '#question-inventory'; ?>
        <div class="audit-table-wrap"><table class="audit-table"><thead><tr><th scope="col">Question</th><th scope="col">Board · subject · topic</th><th scope="col">Question state</th><th scope="col">Audit state</th><th scope="col">Verification states</th><th scope="col">Findings</th></tr></thead><tbody>
            <?php foreach ((array) $questionList['items'] as $questionRow): $questionUrl = '/question-audit/question?' . http_build_query(['id' => (string) ($questionRow['question_id'] ?? ''), 'source' => (string) ($questionRow['source'] ?? 'CANONICAL'), 'key' => (string) ($questionRow['question_key'] ?? ''), 'return' => $questionReturn]); ?>
                <tr><td><a class="audit-question-link" href="<?= $escape($questionUrl) ?>">#<?= $escape($questionRow['question_id'] ?? '') ?></a><small><?= $escape($questionRow['source'] ?? '') ?><?php if (($questionRow['source'] ?? '') === 'PENDING_PROPOSAL'): ?> · <?= $escape($questionRow['workflow_state'] ?? '') ?> · revision <?= (int) ($questionRow['proposal_revision_count'] ?? 0) ?><?php endif; ?></small></td><td><?= $escape($questionRow['board_id'] ?? '') ?><small><?= $escape($questionRow['subject_id'] ?? '') ?></small><small><?= $escape($questionRow['topic_id'] ?? '') ?></small></td><td><?= $escape($questionRow['approval_state'] ?? '') ?></td><td><?= $escape($questionRow['audit_status'] ?? '') ?></td><td><?= $escape(implode(', ', (array) ($questionRow['verification_states'] ?? []))) ?><?php if ((int) ($questionRow['investigation_count'] ?? 0) > 0): ?><small><?= (int) $questionRow['investigation_count'] ?> investigation records</small><?php endif; ?></td><td><?= (int) ($questionRow['finding_count'] ?? 0) ?></td></tr>
            <?php endforeach; ?>
        </tbody></table></div>
        <nav class="audit-pagination" aria-label="Question inventory pages"><span><?= count($questionList['items']) ?> shown of <?= (int) $questionList['total'] ?></span><div><?php if ((int) $questionList['page'] > 1): ?><a class="button button-outline" rel="prev" href="<?= $escape($questionPageUrl((int) $questionList['page'] - 1)) ?>">Previous</a><?php endif; ?><?php if ((int) $questionList['page'] < (int) $questionList['pages']): ?><a class="button button-outline" rel="next" href="<?= $escape($questionPageUrl((int) $questionList['page'] + 1)) ?>">Next</a><?php endif; ?></div></nav>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="card audit-execution" aria-labelledby="audit-run-heading">
    <div class="audit-section-heading"><div><h2 id="audit-run-heading">Run or resume an audit</h2><p>Each request checks up to <?= (int) \App\Services\Question\QuestionAuditService::BATCH_SIZE ?> questions, saves a checkpoint, and runs a separate bounded duplicate pass.</p></div><span>JSON and SQLite storage supported</span></div>
    <form id="question-audit-run-form" method="post" action="/question-audit/run">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken ?? '') ?>">
        <div class="audit-run-fields">
            <label>Audit scope<select name="mode" id="audit-mode"><option value="all">All questions and pending proposals</option><option value="board">Selected board</option><option value="subject">Selected subject</option><option value="question">Single question</option><option value="changed">Changed or stale questions</option><option value="unresolved">Questions with unresolved findings</option></select></label>
            <label>Board<select name="board"><option value="">Choose a board</option><?php foreach ((array) ($catalog['boards'] ?? []) as $id => $label): ?><option value="<?= $escape($id) ?>"><?= $escape($label) ?> (<?= $escape($id) ?>)</option><?php endforeach; ?></select></label>
            <label>Subject<select name="subject"><option value="">Choose a subject</option><?php foreach ((array) ($catalog['subjects'] ?? []) as $subject): ?><option value="<?= $escape($subject) ?>"><?= $escape($subject) ?></option><?php endforeach; ?></select></label>
            <label>Question ID<input type="text" name="question_id" inputmode="text" maxlength="100" placeholder="For a single-question run"></label>
        </div>
        <div class="audit-actions"><button class="button" type="submit" id="audit-start-button"<?= $activeRun !== null && !$runRuleMismatch ? ' disabled' : '' ?>><?= $runRuleMismatch ? 'Start with current audit rules' : 'Run selected audit' ?></button>
        <?php if ($activeRun !== null && $runRuleMismatch): ?><span class="audit-active-run" role="status">Run <?= $escape($activeRun['run_id'] ?? '') ?> is incomplete under rules <?= $escape($activeRun['audit_version'] ?? 'unknown') ?>. Starting this run archives its checkpoint and records why it cannot resume safely.</span>
        <?php elseif ($activeRun !== null): ?><button class="button button-outline" type="button" id="audit-resume-button" data-run-id="<?= $escape($activeRun['run_id'] ?? '') ?>"><?= $runIsCancelled ? 'Resume from saved checkpoint' : 'Resume active run' ?></button><?php if ($runIsRunning): ?><button class="button button-outline" type="button" id="audit-cancel-button">Cancel after current checkpoint</button><span class="audit-active-run">An audit is in progress.</span><?php elseif ($runIsCancelled): ?><span class="audit-active-run">Audit cancelled at a saved checkpoint. Resume to continue.</span><?php endif; ?><?php endif; ?></div>
    </form>
    <div id="audit-progress-panel" class="audit-progress-panel<?= $activeRun !== null ? ' is-active' : '' ?>" aria-live="polite" data-active="<?= $activeRun !== null ? '1' : '0' ?>" data-status="<?= $escape($activeRun['status'] ?? '') ?>" data-rule-mismatch="<?= $runRuleMismatch ? '1' : '0' ?>" data-batch-size="<?= (int) \App\Services\Question\QuestionAuditService::BATCH_SIZE ?>">
        <div class="audit-progress-top"><strong id="audit-progress-label"><?= $runRuleMismatch ? 'Incomplete run · rule version changed' : ($runIsCancelled ? 'CANCELLED · checkpoint saved' : ($activeRun !== null ? 'Audit in progress' : 'No active run')) ?></strong><span id="audit-progress-percent"><?= (int) ($activeRun['progress_percent'] ?? 0) ?>%</span></div>
        <progress id="audit-progress" max="100" value="<?= (int) ($activeRun['progress_percent'] ?? 0) ?>"></progress>
        <p id="audit-progress-detail"><?php if ($activeRun !== null): ?><?= number_format((int) ($activeRun['processed'] ?? 0)) ?> processed · <?= number_format((int) ($activeRun['remaining'] ?? 0)) ?> remaining · <?= $escape($activeRun['stage'] ?? '') ?><?php else: ?>Progress, processed/remaining count, stage, and last saved checkpoint appear here.<?php endif; ?></p>
        <p id="audit-progress-error" role="alert"></p>
    </div>
</section>

<section class="card audit-severity-section" aria-labelledby="audit-severity-heading">
    <h2 id="audit-severity-heading">Finding severity</h2>
    <div class="audit-severity-grid"><?php foreach (['CRITICAL', 'HIGH', 'MEDIUM', 'LOW', 'INFORMATIONAL'] as $severity): ?><a href="/question-audit?<?= $escape(http_build_query(['severity' => $severity, 'queue' => 'ALL', 'status' => 'ALL'])) ?>#findings"><span class="severity-pill severity-<?= strtolower($severity) ?>"><?= $escape($severity) ?></span><strong><?= number_format((int) ($severityCounts[$severity] ?? 0)) ?></strong></a><?php endforeach; ?></div>
</section>

<section class="card audit-queue-shortcuts" aria-labelledby="audit-queue-heading">
    <h2 id="audit-queue-heading">Prioritized review queues</h2>
    <p>The default findings list shows open review work. Generic unverified status stays on the question record and remains available in the question inventory.</p>
    <nav aria-label="Prioritized question audit queues">
        <?php foreach (['DEFECTS'=>'Potential scoring and answer issues','SOURCE_TASKS'=>'Specific source tasks','DUPLICATES'=>'Duplicate groups','EDITORIAL'=>'Editorial concerns','COVERAGE'=>'Content coverage observations','HISTORICAL'=>'Historical ARCH/REE and Question 1610','UNVERIFIED'=>'Historical generic review rows'] as $queue => $label): ?>
            <a class="button button-outline" href="/question-audit?<?= $escape(http_build_query(['queue' => $queue, 'status' => $queue === 'UNVERIFIED' ? 'ALL' : 'OPEN'])) ?>#findings"><?= $escape($label) ?></a>
        <?php endforeach; ?>
        <a class="button button-outline" href="/question-audit?<?= $escape(http_build_query(['question_list' => 1, 'verification_state' => 'QUALIFIED_REVIEW_REQUIRED'])) ?>#question-inventory">Questions needing qualified review</a>
        <a class="button button-outline" href="/question-audit?<?= $escape(http_build_query(['question_list' => 1, 'verification_state' => 'SOURCE_VERIFICATION_REQUIRED'])) ?>#question-inventory">Questions needing source verification</a>
    </nav>
</section>

<section id="findings" class="card audit-findings-section" aria-labelledby="audit-findings-heading">
    <div class="audit-section-heading"><div><h2 id="audit-findings-heading">Findings explorer</h2><p><?= number_format((int) ($page['total'] ?? 0)) ?> matching findings · page <?= (int) ($page['page'] ?? 1) ?> of <?= (int) ($page['pages'] ?? 1) ?></p></div><a class="button button-outline" href="/question-audit/export?format=csv&amp;<?= $escape(http_build_query(array_filter($filters, static fn(mixed $v): bool => is_scalar($v) && (string) $v !== ''))) ?>">Export filtered CSV</a></div>
    <form class="audit-filter-form" method="get" action="/question-audit#findings">
        <label>Search<input type="search" name="search" value="<?= $escape($filters['search'] ?? '') ?>" placeholder="Question ID, evidence, subject"></label>
        <label>Board<select name="board"><option value="">All boards</option><?php foreach ((array) ($catalog['boards'] ?? []) as $id => $label): ?><option value="<?= $escape($id) ?>"<?= ($filters['board'] ?? '') === $id ? ' selected' : '' ?>><?= $escape($label) ?></option><?php endforeach; ?></select></label>
        <label>Subject<select name="subject"><option value="">All subjects</option><?php foreach ((array) ($catalog['subjects'] ?? []) as $subject): ?><option value="<?= $escape($subject) ?>"<?= ($filters['subject'] ?? '') === $subject ? ' selected' : '' ?>><?= $escape($subject) ?></option><?php endforeach; ?></select></label>
        <label>Topic<input type="search" name="topic" list="audit-topic-list" value="<?= $escape($filters['topic'] ?? '') ?>"><datalist id="audit-topic-list"><?php foreach ((array) ($catalog['topics'] ?? []) as $topic): ?><option value="<?= $escape($topic) ?>"><?php endforeach; ?></datalist></label>
        <label>Question ID<input type="search" name="question_id" value="<?= $escape($filters['question_id'] ?? '') ?>"></label>
        <label>Severity<select name="severity"><option value="">All</option><?php foreach (['CRITICAL','HIGH','MEDIUM','LOW','INFORMATIONAL'] as $value): ?><option value="<?= $value ?>"<?= ($filters['severity'] ?? '') === $value ? ' selected' : '' ?>><?= $value ?></option><?php endforeach; ?></select></label>
        <label>Finding category<select name="category"><option value="">All categories</option><?php foreach (\App\Services\Question\QuestionAuditService::categories() as $value): ?><option value="<?= $escape($value) ?>"<?= ($filters['category'] ?? '') === $value ? ' selected' : '' ?>><?= $escape(str_replace('_', ' ', $value)) ?></option><?php endforeach; ?></select></label>
        <label>Review queue<select name="queue"><?php foreach (['PRIORITY'=>'Actionable priority','DEFECTS'=>'Potential defects','SOURCE_TASKS'=>'Specific source tasks','UNVERIFIED'=>'Historical generic review','DUPLICATES'=>'Duplicate groups','EDITORIAL'=>'Editorial concerns','COVERAGE'=>'Coverage observations','HISTORICAL'=>'Historical review','ALL'=>'All queue types'] as $value => $label): ?><option value="<?= $value ?>"<?= ($filters['queue'] ?? 'PRIORITY') === $value ? ' selected' : '' ?>><?= $escape($label) ?></option><?php endforeach; ?></select></label>
        <label>Finding status<select name="status"><?php foreach (['OPEN'=>'Open only','REOPENED'=>'Reopened only','STALE'=>'Stale history','RESOLVED'=>'Resolved history','DISMISSED'=>'Dismissed history','ALL'=>'All statuses'] as $value => $label): ?><option value="<?= $value ?>"<?= ($filters['status'] ?? 'OPEN') === $value ? ' selected' : '' ?>><?= $escape($label) ?></option><?php endforeach; ?></select></label>
        <label>Review status<input type="search" name="review_status" value="<?= $escape($filters['review_status'] ?? '') ?>" placeholder="NOT_REVIEWED"></label>
        <label>Review category<select name="review_category"><option value="">All review categories</option><?php foreach (\App\Services\Question\QuestionAuditService::categories() as $value): ?><option value="<?= $escape($value) ?>"<?= ($filters['review_category'] ?? '') === $value ? ' selected' : '' ?>><?= $escape(str_replace('_', ' ', $value)) ?></option><?php endforeach; ?></select></label>
        <label>Verification classification<select name="classification"><option value="">All classifications</option><?php foreach (['AUTOMATED_CONFIRMED_DEFECT','HEURISTIC_REVIEW_CUE','SOURCE_VERIFICATION_REQUIRED','QUALIFIED_REVIEW_REQUIRED'] as $value): ?><option value="<?= $value ?>"<?= ($filters['classification'] ?? '') === $value ? ' selected' : '' ?>><?= $escape($value) ?></option><?php endforeach; ?></select></label>
        <label>Question state<select name="approval_state"><option value="">All states</option><?php foreach (['APPROVED','DRAFT','ACTIVE','PENDING_PROPOSAL','QUARANTINED','DISABLED','OTHER'] as $value): ?><option value="<?= $value ?>"<?= ($filters['approval_state'] ?? '') === $value ? ' selected' : '' ?>><?= $value ?></option><?php endforeach; ?></select></label>
        <label>Duplicate group<input type="search" name="duplicate_group" value="<?= $escape($filters['duplicate_group'] ?? '') ?>"></label>
        <label>Assigned reviewer<input type="search" name="assigned_reviewer" value="<?= $escape($filters['assigned_reviewer'] ?? '') ?>"></label>
        <label>Detected from<input type="date" name="date_from" value="<?= $escape($filters['date_from'] ?? '') ?>"></label>
        <label>Detected to<input type="date" name="date_to" value="<?= $escape($filters['date_to'] ?? '') ?>"></label>
        <label>Sort<select name="sort"><?php foreach (['PRIORITY'=>'Review priority','SEVERITY'=>'Severity','AGE'=>'Oldest first','BOARD'=>'Board','SUBJECT'=>'Subject'] as $value => $label): ?><option value="<?= $value ?>"<?= ($page['sort'] ?? 'PRIORITY') === $value ? ' selected' : '' ?>><?= $escape($label) ?></option><?php endforeach; ?></select></label>
        <label>Rows<select name="per_page"><?php foreach ([25,50,100] as $size): ?><option value="<?= $size ?>"<?= (int) ($page['per_page'] ?? 25) === $size ? ' selected' : '' ?>><?= $size ?></option><?php endforeach; ?></select></label>
        <button class="button" type="submit">Apply filters</button><a class="button button-outline" href="/question-audit#findings">Clear</a>
    </form>
    <?php if (($page['items'] ?? []) === []): ?><div class="audit-empty-state"><strong>No findings match these filters.</strong><p>Change a filter or run an audit for the selected scope.</p></div><?php else: ?>
    <form id="audit-bulk-form" method="post" action="/question-audit/bulk">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken ?? '') ?>"><input type="hidden" name="return" value="<?= $escape($returnUrl) ?>">
        <div class="audit-bulk-bar"><label><input type="checkbox" id="audit-select-page"> Select this page</label><select name="action" aria-label="Bulk action"><option value="MARK_REVIEW">Mark selected for academic review</option><option value="REQUEST_SOURCE">Request source verification</option><option value="SET_REVIEW_CATEGORY">Assign review category to selected</option><option value="RERUN_SELECTED">Rerun selected question audits</option></select><select name="review_category" aria-label="Review category"><?php foreach (\App\Services\Question\QuestionAuditService::categories() as $category): ?><option value="<?= $escape($category) ?>"><?= $escape(str_replace('_', ' ', $category)) ?></option><?php endforeach; ?></select><button class="button button-outline" type="submit">Apply selected</button><button class="button button-outline" type="button" id="audit-export-selected">Export selected</button><small>Bulk actions cannot approve questions or dismiss findings.</small></div>
        <div class="audit-table-wrap"><table class="audit-table"><thead><tr><th scope="col">Select</th><th scope="col">Question</th><th scope="col">Board · subject · topic</th><th scope="col">Finding</th><th scope="col">Evidence / reason</th><th scope="col">State</th><th scope="col">Detected</th></tr></thead><tbody>
        <?php foreach ((array) $page['items'] as $finding): $questionUrl = '/question-audit/question?' . http_build_query(['id' => (string) ($finding['question_id'] ?? ''), 'source' => (string) ($finding['source'] ?? 'CANONICAL'), 'key' => (string) ($finding['question_key'] ?? ''), 'return' => $returnUrl]); ?>
            <tr><td><input class="audit-row-select" type="checkbox" name="selected_ids[]" value="<?= $escape((string) ($finding['question_key'] ?? ((string) ($finding['source'] ?? 'CANONICAL') . ':' . (string) ($finding['question_id'] ?? '')))) ?>" aria-label="Select question <?= $escape($finding['question_id'] ?? '') ?> (<?= $escape($finding['source'] ?? '') ?>)"></td>
                <td><a class="audit-question-link" href="<?= $escape($questionUrl) ?>">#<?= $escape($finding['question_id'] ?? '') ?></a><small><?= $escape($finding['source'] ?? '') ?></small></td>
                <td><?= $escape($finding['board_id'] ?? '') ?><small><?= $escape($finding['subject_id'] ?? '') ?></small><small><?= $escape($finding['topic_id'] ?? '') ?></small></td>
                <td><span class="severity-pill severity-<?= strtolower($escape($finding['severity'] ?? 'informational')) ?>"><?= $escape($finding['severity'] ?? '') ?></span><strong><?= $escape($finding['title'] ?? $finding['code'] ?? '') ?></strong><small><?= $escape($finding['category'] ?? '') ?> · <?= $escape($finding['classification'] ?? '') ?></small></td>
                <td><details><summary>View evidence</summary><p><?= $escape($finding['evidence'] ?? '') ?></p><p class="audit-reason"><?= $escape($finding['reason'] ?? '') ?></p></details></td>
                <td><?= $escape($finding['status'] ?? '') ?><small><?= $escape($finding['review_status'] ?? 'NOT_REVIEWED') ?></small><small><?= $escape($finding['review_category'] ?? '') ?></small></td>
                <td><time datetime="<?= $escape($finding['detected_at'] ?? '') ?>"><?= $escape($finding['detected_at'] ?? '') ?></time></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </form>
    <nav class="audit-pagination" aria-label="Findings pages"><span><?= count($page['items']) ?> shown of <?= (int) $page['total'] ?></span><div><?php if ((int) $page['page'] > 1): ?><a class="button button-outline" rel="prev" href="<?= $escape($queryForPage((int) $page['page'] - 1)) ?>">Previous</a><?php endif; ?><?php if ((int) $page['page'] < (int) $page['pages']): ?><a class="button button-outline" rel="next" href="<?= $escape($queryForPage((int) $page['page'] + 1)) ?>">Next</a><?php endif; ?></div></nav>
    <?php endif; ?>
</section>
<script src="/assets/js/question-audit.js" defer></script>
