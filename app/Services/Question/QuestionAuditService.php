<?php

declare(strict_types=1);

namespace App\Services\Question;

use App\Contracts\StorageInterface;
use App\Core\App;
use App\Services\Shared\RepositorySnapshotCache;
use App\Services\Shared\TaxonomyStorageService;
use RuntimeException;

/**
 * Resumable, deterministic screening for the Question Audit Center.
 * Audit rows live in their own storage collections; this service never writes
 * canonical question content.
 */
final class QuestionAuditService
{
    public const RULE_VERSION = '1.1.4';
    public const PAGE_SIZE = 25;
    public const MAX_PAGE_SIZE = 100;
    // Keep each website checkpoint bounded while reducing repeated whole-file
    // JSON persistence work. Termux measurements at 100 records peaked below
    // 12 seconds per request; 150 preserves headroom under ordinary PHP proxy
    // limits while cutting the number of large collection rewrites.
    public const BATCH_SIZE = 150;
    private const RUNS = 'question-audit-runs';
    private const ITEMS = 'question-audit-run-items';
    private const RECORDS = 'question-audit-records';
    private const FINDINGS = 'question-audit-findings';
    private const REVIEWS = 'question-audit-review-state';
    private const BOARD_LABELS = [
        'let' => 'LET', 'civil-service' => 'CSE', 'criminologist' => 'CLE',
        'nursing' => 'NLE', 'psychometrician' => 'PLE', 'civil-engineering' => 'CE',
        'cpa' => 'CPA', 'mechanical-engineering' => 'ME',
        'registered-electrical-engineering' => 'REE', 'architecture' => 'ARCH',
    ];
    private const CATEGORIES = [
        'STRUCTURAL_INTEGRITY', 'QUESTION_QUALITY', 'ANSWER_EXPLANATION',
        'DUPLICATE_SIMILARITY', 'ACADEMIC_SCOPE', 'SOURCE_EVIDENCE',
        'COVERAGE_OBSERVATION',
    ];
    private const RULE_GROUPS = [
        ['category' => 'STRUCTURAL_INTEGRITY', 'detection_type' => 'DETERMINISTIC', 'classification' => 'AUTOMATED_CONFIRMED_DEFECT', 'codes' => [
            'MISSING_QUESTION_ID', 'DUPLICATE_QUESTION_ID', 'MISSING_QUESTION_TEXT', 'MISSING_DIFFICULTY_METADATA',
            'INVALID_DIFFICULTY_METADATA', 'MISSING_CHOICES', 'EMPTY_CHOICE', 'DUPLICATE_ANSWER_CHOICES',
            'DUPLICATE_CHOICE_IDS', 'INVALID_ANSWER_KEY', 'MULTIPLE_CORRECT_MARKERS', 'INVALID_QUESTION_TYPE',
            'MISSING_REQUIRED_VISUAL', 'MALFORMED_MATH_NOTATION', 'MISSING_CALCULATION_METADATA',
        ]],
        ['category' => 'ACADEMIC_SCOPE', 'detection_type' => 'DETERMINISTIC', 'classification' => 'AUTOMATED_CONFIRMED_DEFECT', 'codes' => [
            'INVALID_BOARD_MAPPING', 'MISSING_SUBJECT_MAPPING',
        ]],
        ['category' => 'QUESTION_QUALITY', 'detection_type' => 'HEURISTIC', 'classification' => 'HEURISTIC_REVIEW_CUE', 'codes' => [
            'POSSIBLE_ANSWER_LEAKAGE', 'INCOMPLETE_STEM_REVIEW', 'AMBIGUOUS_WORDING_CUE',
            'CONTRADICTORY_WORDING_CUE', 'REPEATED_STEM_PHRASE_CUE', 'NEGATIVE_WORDING_REVIEW', 'POSSIBLY_INCOMPLETE_CONTEXT',
            'DISTRACTOR_LENGTH_OUTLIER', 'EDITORIAL_TEXT_CONCERN',
        ]],
        ['category' => 'ANSWER_EXPLANATION', 'detection_type' => 'HEURISTIC', 'classification' => 'HEURISTIC_REVIEW_CUE', 'codes' => [
            'ANSWER_EXPLANATION_CONFLICT_CUE', 'EXPLANATION_CONTRADICTION_REVIEW', 'EXPLANATION_REPEATS_ANSWER',
            'INCONSISTENT_UNITS_REVIEW', 'NUMERIC_EXPLANATION_MISMATCH_CUE',
        ]],
        ['category' => 'ANSWER_EXPLANATION', 'detection_type' => 'DETERMINISTIC', 'classification' => 'AUTOMATED_CONFIRMED_DEFECT', 'codes' => [
            'MISSING_EXPLANATION', 'NUMERICAL_FORMULA_METADATA_MISMATCH',
        ]],
        ['category' => 'DUPLICATE_SIMILARITY', 'detection_type' => 'HEURISTIC', 'classification' => 'HEURISTIC_REVIEW_CUE', 'codes' => [
            'EXACT_DUPLICATE', 'REORDERED_CHOICE_DUPLICATE', 'NEAR_DUPLICATE_STEM', 'REPEATED_EXPLANATION',
        ]],
        ['category' => 'DUPLICATE_SIMILARITY', 'detection_type' => 'DETERMINISTIC_COMPARISON', 'classification' => 'QUALIFIED_REVIEW_REQUIRED', 'codes' => [
            'CONFLICTING_DUPLICATE_ANSWER',
        ]],
        ['category' => 'ACADEMIC_SCOPE', 'detection_type' => 'QUALIFIED_REVIEW', 'classification' => 'QUALIFIED_REVIEW_REQUIRED', 'codes' => [
            'SUBJECT_MAPPING_REVIEW', 'MISSING_TOPIC_MAPPING', 'TOPIC_MAPPING_REVIEW',
            'ARCH_REE_SCOPE_REVIEW', 'QUESTION_1610_REVIEW',
        ]],
        ['category' => 'ACADEMIC_SCOPE', 'detection_type' => 'QUESTION_LEVEL_OBLIGATION', 'classification' => 'QUALIFIED_REVIEW_REQUIRED', 'codes' => ['QUALIFIED_CONTENT_REVIEW']],
        ['category' => 'COVERAGE_OBSERVATION', 'detection_type' => 'QUALIFIED_REVIEW', 'classification' => 'QUALIFIED_REVIEW_REQUIRED', 'codes' => [
            'THIN_STUDY_CONTENT_COVERAGE',
        ]],
        ['category' => 'ANSWER_EXPLANATION', 'detection_type' => 'QUALIFIED_REVIEW', 'classification' => 'QUALIFIED_REVIEW_REQUIRED', 'codes' => [
            'NUMERICAL_ANSWER_METADATA_DISAGREEMENT',
        ]],
        ['category' => 'SOURCE_EVIDENCE', 'detection_type' => 'SOURCE_VERIFICATION', 'classification' => 'SOURCE_VERIFICATION_REQUIRED', 'codes' => [
            'CURRENT_SOURCE_REQUIRED', 'CURRENT_SOURCE_CURRENTNESS_REVIEW_REQUIRED', 'BROKEN_SOURCE_REFERENCE',
            'SOURCE_EDITION_OR_DATE_MISSING', 'SOURCE_URL_FORMAT_INVALID', 'MISSING_SOURCE_REFERENCE',
        ]],
        ['category' => 'SOURCE_EVIDENCE', 'detection_type' => 'QUESTION_LEVEL_OBLIGATION', 'classification' => 'SOURCE_VERIFICATION_REQUIRED', 'codes' => ['SOURCE_CLAIM_REVIEW_REQUIRED']],
    ];
    private StorageInterface $storage;
    private string $storagePath;
    private ?array $sourceIndexCache = null;
    private ?array $sourceRecordsCache = null;
    private ?array $inventoryCache = null;
    private ?array $findingCache = null;
    private array $studyCoverageCache = [];
    private array $studyAvailabilityByBoard = [];

    public function __construct(?StorageInterface $storage = null, ?string $storagePath = null)
    {
        $this->storage = $storage ?? App::storage();
        $config = (array) App::config('database', []);
        $this->storagePath = $storagePath ?? (string) ($config['path'] ?? '');
    }

    /** @return list<string> */
    public static function categories(): array { return self::CATEGORIES; }

    /** @return list<array{code:string,category:string,detection_type:string,classification:string}> */
    public static function ruleRegistry(): array
    {
        $rules = [];
        foreach (self::RULE_GROUPS as $group) {
            foreach ($group['codes'] as $code) {
                $rules[] = [
                    'code' => $code,
                    'category' => $group['category'],
                    'detection_type' => $group['detection_type'],
                    'classification' => $group['classification'],
                ];
            }
        }
        return $rules;
    }

    /** @return array<string,mixed> */
    public function summary(): array
    {
        $cacheSources = RepositorySnapshotCache::sourcePathsForCollections([
            'questions', 'academic-correction-proposals', 'academic-proposal-workflow',
            self::RUNS, self::ITEMS, self::RECORDS, self::FINDINGS, self::REVIEWS,
        ]);
        $cacheSources[] = dirname(__DIR__, 3) . '/docs/reports/batch-713-cohort-disposition.json';
        $cacheSources[] = __FILE__;
        $cacheable = in_array((string) (App::config('database', [])['driver'] ?? 'json'), ['json', 'sqlite'], true);
        if ($cacheable) {
            $cached = RepositorySnapshotCache::load('question-audit-summary', $cacheSources, self::RULE_VERSION . '-summary-v3');
            if ($cached !== null) return $cached;
        }
        $inventory = $this->inventory();
        $records = $this->indexById($this->storage->all(self::RECORDS));
        $findings = $this->allFindings();
        $run = $this->currentRun();
        $states = ['APPROVED' => 0, 'ACTIVE' => 0, 'DRAFT' => 0, 'PENDING_PROPOSAL' => 0, 'QUARANTINED' => 0, 'DISABLED' => 0, 'OTHER' => 0];
        $boards = [];
        foreach (self::BOARD_LABELS as $id => $label) {
            $boards[$id] = ['id' => $id, 'label' => $label, 'total' => 0, 'audited' => 0, 'findings' => 0, 'total_findings' => 0, 'human_review' => 0, 'source_review' => 0, 'states' => [], 'classifications' => [], 'active_classifications' => [], 'stale_classifications' => [], 'severity_counts' => [], 'category_counts' => [], 'affected_keys' => []];
        }
        $subjects = [];
        $audited = $confirmedQuestions = $humanReview = $sourceReview = $sourceVerified = $noAutomated = $stale = $humanVerified = $heuristicQuestions = 0;
        $questionVerificationCounts = array_fill_keys(['AUTOMATED_CONFIRMED_DEFECT', 'HEURISTIC_REVIEW_CUE', 'SOURCE_VERIFICATION_REQUIRED', 'SOURCE_CHECK_COMPLETED', 'QUALIFIED_REVIEW_REQUIRED', 'HUMAN_VERIFIED', 'NO_AUTOMATED_FINDING'], 0);
        foreach ($inventory['items'] as $item) {
            $state = (string) $item['approval_state'];
            $states[$state] = ($states[$state] ?? 0) + 1;
            $board = (string) $item['board_id'];
            if (!isset($boards[$board])) $boards[$board] = ['id' => $board, 'label' => strtoupper($board ?: 'UNKNOWN'), 'total' => 0, 'audited' => 0, 'findings' => 0, 'total_findings' => 0, 'human_review' => 0, 'source_review' => 0, 'states' => [], 'classifications' => [], 'active_classifications' => [], 'stale_classifications' => [], 'severity_counts' => [], 'category_counts' => [], 'affected_keys' => []];
            $boards[$board]['total']++;
            $boards[$board]['states'][$state] = ($boards[$board]['states'][$state] ?? 0) + 1;
            $subject = (string) ($item['subject_id'] ?: 'UNKNOWN');
            $subjectKey = $board . "\0" . $subject;
            $subjects[$subjectKey] ??= ['board_id' => $board, 'subject_id' => $subject, 'total' => 0, 'audited' => 0, 'open_findings' => 0, 'unique_affected' => 0, 'questions_confirmed_defect' => 0, 'questions_heuristic_cue' => 0, 'questions_source_verification' => 0, 'questions_qualified_review' => 0, 'questions_human_verified' => 0, 'questions_no_automated_finding' => 0, 'finding_classifications' => [], 'active_classifications' => [], 'stale_classifications' => [], 'severity_counts' => [], 'category_counts' => []];
            $subjects[$subjectKey]['total']++;
            $recordId = (string) $item['audit_record_id'];
            $record = $records[$recordId] ?? null;
            if (!is_array($record)) continue;
            if (($record['audit_status'] ?? '') === 'STALE'
                || ($record['audit_version'] ?? '') !== self::RULE_VERSION
                || ($record['content_fingerprint'] ?? '') !== $item['content_fingerprint']) {
                $stale++;
                continue;
            }
            $audited++;
            $boards[$board]['audited']++;
            $subjects[$subjectKey]['audited']++;
            if (($record['academic_verification_status'] ?? '') === 'QUALIFIED_REVIEW_REQUIRED') {
                $humanReview++;
                $boards[$board]['human_review']++;
                $subjects[$subjectKey]['questions_qualified_review']++;
            }
            if (($record['source_verification_status'] ?? '') === 'SOURCE_VERIFICATION_REQUIRED') {
                $sourceReview++;
                $boards[$board]['source_review']++;
                $subjects[$subjectKey]['questions_source_verification']++;
                $questionVerificationCounts['SOURCE_VERIFICATION_REQUIRED']++;
            } elseif (($record['source_verification_status'] ?? '') === 'HUMAN_VERIFIED') {
                $sourceVerified++;
                $boards[$board]['source_verified'] = ($boards[$board]['source_verified'] ?? 0) + 1;
                $subjects[$subjectKey]['questions_source_verified'] = ($subjects[$subjectKey]['questions_source_verified'] ?? 0) + 1;
                $questionVerificationCounts['SOURCE_CHECK_COMPLETED']++;
            }
            if (!empty($record['human_verified'])) { $humanVerified++; $questionVerificationCounts['HUMAN_VERIFIED']++; $subjects[$subjectKey]['questions_human_verified']++; }
            if (empty($record['automated_findings'])) { $noAutomated++; $questionVerificationCounts['NO_AUTOMATED_FINDING']++; $subjects[$subjectKey]['questions_no_automated_finding']++; }
            if (!empty($record['confirmed_defect'])) { $confirmedQuestions++; $questionVerificationCounts['AUTOMATED_CONFIRMED_DEFECT']++; $subjects[$subjectKey]['questions_confirmed_defect']++; }
            if (!empty($record['quality_cue'])) { $heuristicQuestions++; $questionVerificationCounts['HEURISTIC_REVIEW_CUE']++; $subjects[$subjectKey]['questions_heuristic_cue']++; }
            if (($record['academic_verification_status'] ?? '') === 'QUALIFIED_REVIEW_REQUIRED') $questionVerificationCounts['QUALIFIED_REVIEW_REQUIRED']++;
        }
        $bySeverity = array_fill_keys(['CRITICAL', 'HIGH', 'MEDIUM', 'LOW', 'INFORMATIONAL'], 0);
        $byCategory = [];
        $statusCounts = ['OPEN' => 0, 'RESOLVED' => 0, 'DISMISSED' => 0, 'REOPENED' => 0, 'STALE' => 0];
        $findingClassificationCounts = array_fill_keys(['AUTOMATED_CONFIRMED_DEFECT', 'HEURISTIC_REVIEW_CUE', 'SOURCE_VERIFICATION_REQUIRED', 'QUALIFIED_REVIEW_REQUIRED'], 0);
        $affectedQuestions = [];
        foreach ($findings as $finding) {
            if (!is_array($finding)) continue;
            $severity = strtoupper((string) ($finding['severity'] ?? 'INFORMATIONAL'));
            $bySeverity[$severity] = ($bySeverity[$severity] ?? 0) + 1;
            $category = (string) ($finding['category'] ?? 'UNKNOWN');
            $byCategory[$category] = ($byCategory[$category] ?? 0) + 1;
            $status = strtoupper((string) ($finding['status'] ?? 'OPEN'));
            $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;
            $classification = (string) ($finding['classification'] ?? '');
            if (isset($findingClassificationCounts[$classification])) $findingClassificationCounts[$classification]++;
            $board = (string) ($finding['board_id'] ?? '');
            $subject = (string) (($finding['subject_id'] ?? '') ?: 'UNKNOWN');
            $questionKey = (string) ($finding['question_key'] ?? '');
            $linkedRecord = $records[(string) ($finding['audit_record_id'] ?? '')] ?? null;
            $currentOpen = in_array($status, ['OPEN', 'REOPENED'], true)
                && ($finding['audit_version'] ?? '') === self::RULE_VERSION
                && is_array($linkedRecord)
                && ($linkedRecord['audit_status'] ?? '') !== 'STALE'
                && ($linkedRecord['audit_version'] ?? '') === self::RULE_VERSION
                && ($linkedRecord['content_fingerprint'] ?? '') === ($finding['content_fingerprint'] ?? '');
            if ($questionKey !== '') {
                $affectedQuestions[$questionKey] = true;
                if (isset($boards[$board])) $boards[$board]['affected_keys'][$questionKey] = true;
                $subjectKey = $board . "\0" . $subject;
                if (isset($subjects[$subjectKey])) {
                    $subjects[$subjectKey]['affected_keys'][$questionKey] = true;
                    $subjects[$subjectKey]['finding_classifications'][$classification] = ($subjects[$subjectKey]['finding_classifications'][$classification] ?? 0) + 1;
                }
            }
            $boards[$board]['total_findings'] = ($boards[$board]['total_findings'] ?? 0) + 1;
            $boards[$board]['classifications'][$classification] = ($boards[$board]['classifications'][$classification] ?? 0) + 1;
            if ($currentOpen) $boards[$board]['active_classifications'][$classification] = ($boards[$board]['active_classifications'][$classification] ?? 0) + 1;
            if ($status === 'STALE') $boards[$board]['stale_classifications'][$classification] = ($boards[$board]['stale_classifications'][$classification] ?? 0) + 1;
            $boards[$board]['severity_counts'][$severity] = ($boards[$board]['severity_counts'][$severity] ?? 0) + 1;
            $boards[$board]['category_counts'][$category] = ($boards[$board]['category_counts'][$category] ?? 0) + 1;
            $subjectKey = $board . "\0" . $subject;
            if (isset($subjects[$subjectKey])) {
                $subjects[$subjectKey]['severity_counts'][$severity] = ($subjects[$subjectKey]['severity_counts'][$severity] ?? 0) + 1;
                $subjects[$subjectKey]['category_counts'][$category] = ($subjects[$subjectKey]['category_counts'][$category] ?? 0) + 1;
                if ($currentOpen) $subjects[$subjectKey]['active_classifications'][$classification] = ($subjects[$subjectKey]['active_classifications'][$classification] ?? 0) + 1;
                if ($status === 'STALE') $subjects[$subjectKey]['stale_classifications'][$classification] = ($subjects[$subjectKey]['stale_classifications'][$classification] ?? 0) + 1;
            }
            if ($status === 'OPEN' || $status === 'REOPENED') {
                if (isset($boards[$board])) $boards[$board]['findings']++;
                $subjectKey = $board . "\0" . $subject;
                if (isset($subjects[$subjectKey])) $subjects[$subjectKey]['open_findings']++;
            }
        }
        ksort($byCategory, SORT_STRING);
        foreach ($boards as &$boardSummary) {
            $boardSummary['unique_affected'] = count($boardSummary['affected_keys']);
            unset($boardSummary['affected_keys']);
        }
        unset($boardSummary);
        foreach ($subjects as &$subjectSummary) {
            $subjectSummary['unique_affected'] = count((array) ($subjectSummary['affected_keys'] ?? []));
            unset($subjectSummary['affected_keys']);
        }
        unset($subjectSummary);
        usort($subjects, static fn(array $a, array $b): int => [$a['board_id'], $a['subject_id']] <=> [$b['board_id'], $b['subject_id']]);
        $summary = [
            'total_questions' => count($inventory['items']),
            'canonical_questions' => $inventory['canonical_count'],
            'pending_proposals' => $inventory['proposal_count'],
            'total_proposal_revisions' => $inventory['proposal_revision_count'],
            'total_auditable_records' => count($inventory['items']),
            'audited_questions' => $audited,
            'coverage_percent' => $inventory['error'] !== '' ? 0.0 : ($inventory['items'] === [] ? 100.0 : round(100 * $audited / count($inventory['items']), 2)),
            'stale_questions' => $stale,
            'questions_with_confirmed_defects' => $confirmedQuestions,
            'questions_requiring_human_review' => $humanReview,
            'questions_requiring_source_verification' => $sourceReview,
            'source_checks_completed' => $sourceVerified,
            'questions_with_heuristic_cues' => $heuristicQuestions,
            'questions_without_automated_findings' => $noAutomated,
            'pending_correction_proposals' => $this->pendingCorrectionCount(),
            'pending_academic_proposals' => $this->pendingAcademicProposalCount(),
            'resolved_findings' => $statusCounts['RESOLVED'],
            'reopened_findings' => $statusCounts['REOPENED'],
            'total_findings' => count($findings),
            'unique_affected_questions' => count($affectedQuestions),
            'severity_counts' => $bySeverity,
            'category_counts' => $byCategory,
            'finding_status_counts' => $statusCounts,
            'finding_classification_counts' => $findingClassificationCounts,
            'question_verification_counts' => $questionVerificationCounts,
            'human_verified_questions' => $humanVerified,
            'question_states' => $states,
            'subject_counts' => $this->subjectCounts($inventory['items']),
            'subject_breakdown' => array_values($subjects),
            'proposal_workflow_states' => $inventory['proposal_workflow_states'],
            'boards' => array_values($boards),
            'active_run' => is_array($run) && in_array(($run['status'] ?? ''), ['RUNNING', 'CANCELLED'], true)
                ? $this->runProgress($run) + ['rule_version_mismatch' => ($run['audit_version'] ?? '') !== self::RULE_VERSION]
                : null,
            'last_successful_audit' => $this->lastSuccessfulAudit($run),
            'audit_version' => self::RULE_VERSION,
            'audit_rule_count' => count(self::ruleRegistry()),
            'audit_storage_bytes' => $this->auditStorageBytes(),
            'inventory_fingerprint' => $inventory['inventory_fingerprint'],
            'inventory_error' => $inventory['error'],
        ];
        $summary['catalog'] = $this->catalogFromItems($inventory['items']);
        if ($cacheable) RepositorySnapshotCache::store('question-audit-summary', $cacheSources, self::RULE_VERSION . '-summary-v3', $summary);
        return $summary;
    }

    /** Create an all, scoped, selected, changed-only, or unresolved-only run. */
    public function startRun(array $filters = [], string $mode = 'all', array $selectedIds = []): array
    {
        return $this->withLock(function () use ($filters, $mode, $selectedIds): array {
            $active = $this->currentRun();
            $supersededRun = null;
            if (is_array($active) && in_array(($active['status'] ?? ''), ['RUNNING', 'CANCELLED'], true)) {
                if (($active['audit_version'] ?? '') === self::RULE_VERSION) throw new RuntimeException('AUDIT_RUN_ALREADY_ACTIVE');
                $active['status'] = 'SUPERSEDED_RULE_VERSION_CHANGED';
                $active['completed_at'] = null;
                $active['superseded_at'] = gmdate(DATE_ATOM);
                $active['superseded_reason'] = 'A different audit rule version cannot safely resume this checkpoint.';
                $supersededRun = $active;
            }
            $inventory = $this->inventory(true);
            if ($inventory['error'] !== '') throw new RuntimeException('QUESTION_INVENTORY_UNAVAILABLE:' . $inventory['error']);
            $records = $this->indexById($this->storage->all(self::RECORDS));
            $findings = $this->indexById($this->storage->all(self::FINDINGS));
            $findingsByRecordId = [];
            foreach ($findings as $findingId => $finding) {
                if (is_array($finding)) $findingsByRecordId[(string) ($finding['audit_record_id'] ?? '')][] = $findingId;
            }
            $staleRecordsChanged = false;
            $staleFindingsChanged = false;
            foreach ($inventory['items'] as $item) {
                $previous = $records[(string) $item['audit_record_id']] ?? null;
                if (!is_array($previous) || (($previous['audit_version'] ?? '') === self::RULE_VERSION
                    && ($previous['content_fingerprint'] ?? '') === $item['content_fingerprint'])) continue;
                if (($previous['audit_status'] ?? '') !== 'STALE') {
                    $previous['audit_status'] = 'STALE';
                    $previous['stale_at'] = gmdate(DATE_ATOM);
                    $records[$previous['id']] = $previous;
                    $staleRecordsChanged = true;
                }
                $contentChanged = ($previous['content_fingerprint'] ?? '') !== $item['content_fingerprint'];
                foreach ($findingsByRecordId[(string) $item['audit_record_id']] ?? [] as $findingId) {
                    $finding = $findings[$findingId] ?? null;
                    if (!is_array($finding) || ($finding['audit_record_id'] ?? '') !== $item['audit_record_id']
                        || in_array($finding['status'] ?? '', ['RESOLVED', 'DISMISSED', 'STALE'], true)) continue;
                    $finding['stale_from_status'] = (string) ($finding['status'] ?? 'OPEN');
                    $finding['stale_reason'] = $contentChanged ? 'CONTENT_CHANGED' : 'AUDIT_RULE_VERSION_CHANGED';
                    $finding['status'] = 'STALE';
                    $finding['stale_at'] = gmdate(DATE_ATOM);
                    $findings[$findingId] = $finding;
                    $staleFindingsChanged = true;
                }
            }
            if ($staleRecordsChanged) $this->storage->replace(self::RECORDS, array_values($records));
            if ($staleFindingsChanged) {
                $this->storage->replace(self::FINDINGS, array_values($findings));
                $this->findingCache = null;
            }
            $openByQuestion = [];
            foreach ($findings as $finding) {
                if (is_array($finding) && in_array(($finding['status'] ?? ''), ['OPEN', 'REOPENED', 'STALE'], true)) {
                    $openByQuestion[(string) ($finding['question_key'] ?? '')] = true;
                }
            }
            $selected = array_fill_keys(array_slice(array_values(array_unique(array_map('strval', $selectedIds))), 0, 2000), true);
            $mode = in_array($mode, ['all', 'board', 'subject', 'question', 'changed', 'unresolved'], true) ? $mode : 'all';
            $boardFilter = strtolower($this->text($filters['board'] ?? '', 80));
            $subjectFilter = strtolower($this->text($filters['subject'] ?? '', 120));
            $questionFilter = $this->text($filters['question_id'] ?? '', 100);
            $sourceFilter = strtoupper($this->text($filters['source'] ?? '', 40));
            if (!in_array($sourceFilter, ['', 'CANONICAL', 'PENDING_PROPOSAL'], true)) $sourceFilter = '';
            $items = [];
            foreach ($inventory['items'] as $position => $item) {
                if ($mode === 'board' && ($boardFilter === '' || strtolower($item['board_id']) !== $boardFilter)) continue;
                if ($mode === 'subject' && ($subjectFilter === '' || strtolower($item['subject_id']) !== $subjectFilter)) continue;
                if ($sourceFilter !== '' && $item['source'] !== $sourceFilter) continue;
                if ($mode === 'question' && $questionFilter !== '' && $item['question_id'] !== $questionFilter && !isset($selected[$item['question_id']])) continue;
                if ($mode === 'changed') {
                    $previous = $records[$item['audit_record_id']] ?? null;
                    if (is_array($previous) && ($previous['content_fingerprint'] ?? '') === $item['content_fingerprint'] && ($previous['audit_version'] ?? '') === self::RULE_VERSION && ($previous['audit_status'] ?? '') !== 'STALE') continue;
                }
                if ($mode === 'unresolved' && !isset($openByQuestion[$item['question_key']])) continue;
                if ($selected !== [] && !isset($selected[$item['question_id']]) && !isset($selected[$item['audit_record_id']]) && !isset($selected[$item['question_key']])) continue;
                $items[] = [
                    'id' => '', 'run_id' => '', 'position' => $position,
                    'source' => $item['source'], 'source_index' => $item['source_index'],
                    'question_id' => $item['question_id'], 'question_key' => $item['question_key'],
                    'audit_record_id' => $item['audit_record_id'], 'board_id' => $item['board_id'],
                    'subject_id' => $item['subject_id'], 'topic_id' => $item['topic_id'],
                    'approval_state' => $item['approval_state'], 'content_fingerprint' => $item['content_fingerprint'],
                    'source_duplicate_id_count' => $inventory['duplicate_ids'][$item['question_id']] ?? 0,
                    'data_status' => 'PENDING', 'duplicate_status' => 'PENDING',
                ];
            }
            if ($items === []) throw new RuntimeException('AUDIT_SCOPE_HAS_NO_QUESTIONS');
            $runId = 'audit-' . gmdate('Ymd\THis\Z') . '-' . bin2hex(random_bytes(5));
            if ($supersededRun !== null) {
                $supersededRun['superseded_by'] = $runId;
                $historyRun = $supersededRun;
                $historyRun['id'] = (string) $supersededRun['run_id'];
                $this->upsert(self::RUNS, $historyRun);
            }
            foreach ($items as $offset => &$item) {
                $item['id'] = $runId . '-' . $offset;
                $item['run_id'] = $runId;
            }
            unset($item);
            $run = [
                'id' => 'current', 'run_id' => $runId, 'status' => 'RUNNING',
                'mode' => $mode, 'scope' => ['board' => $boardFilter, 'subject' => $subjectFilter, 'question_id' => $questionFilter],
                'audit_version' => self::RULE_VERSION, 'inventory_fingerprint' => $inventory['inventory_fingerprint'],
                'inventory_total' => count($inventory['items']), 'scope_total' => count($items),
                'processed' => 0, 'failed' => 0, 'duplicate_processed' => 0,
                'stage' => 'STRUCTURAL_AND_QUALITY_CHECKS', 'started_at' => gmdate(DATE_ATOM),
                'completed_at' => null, 'last_checkpoint_at' => gmdate(DATE_ATOM),
                'source_counts' => ['CANONICAL' => $inventory['canonical_count'], 'PENDING_PROPOSAL' => $inventory['proposal_count']],
                'failure_reasons' => [],
            ];
            $this->storage->replace(self::ITEMS, $items);
            $this->upsert(self::RUNS, $run);
            return $this->runProgress($run);
        });
    }

    /** Process one bounded HTTP-sized chunk; callers may repeatedly resume it. */
    public function processBatch(int $limit = self::BATCH_SIZE): array
    {
        return $this->withLock(function () use ($limit): array {
            $run = $this->currentRun();
            if (!is_array($run)) throw new RuntimeException('NO_ACTIVE_AUDIT_RUN');
            if (($run['audit_version'] ?? '') !== self::RULE_VERSION) throw new RuntimeException('AUDIT_RUN_RULE_VERSION_CHANGED_RESTART_REQUIRED');
            if (($run['status'] ?? '') === 'CANCELLED') {
                $run['status'] = 'RUNNING';
                $run['completed_at'] = null;
                $run['resumed_at'] = gmdate(DATE_ATOM);
                $run['resume_count'] = (int) ($run['resume_count'] ?? 0) + 1;
                $run['last_checkpoint_at'] = gmdate(DATE_ATOM);
                $this->upsert(self::RUNS, $run);
            } elseif (($run['status'] ?? '') !== 'RUNNING') throw new RuntimeException('NO_ACTIVE_AUDIT_RUN');
            $limit = max(1, min(self::BATCH_SIZE, $limit));
            $items = $this->storage->all(self::ITEMS);
            $pending = [];
            foreach ($items as $index => $item) {
                if (is_array($item) && ($item['run_id'] ?? '') === ($run['run_id'] ?? '') && ($item['data_status'] ?? '') === 'PENDING') {
                    $pending[$index] = $item;
                    if (count($pending) >= $limit) break;
                }
            }
            if ($pending !== []) {
                // The run queue already contains stable source positions and
                // fingerprints. Rebuilding and hashing all 9K inventory items
                // for every bounded HTTP batch was unnecessary; only load and
                // hydrate source rows needed by this batch.
                [$canonical, $proposals] = $this->rawRecordsForBatch(array_values($pending));
                $records = $this->indexById($this->storage->all(self::RECORDS));
                $findings = $this->indexById($this->storage->all(self::FINDINGS));
                foreach ($pending as $index => $item) {
                    try {
                        $raw = $item['source'] === 'CANONICAL'
                            ? ($canonical[(int) $item['source_index']] ?? null)
                            : ($proposals[(int) $item['source_index']] ?? null);
                        if (!is_array($raw)) throw new RuntimeException('QUESTION_MISSING_FROM_INVENTORY');
                        $normalized = $this->normalizeQuestion($raw, (string) $item['source']);
                        $currentFingerprint = $this->fingerprint($raw, (string) $item['source']);
                        if ($normalized['question_id'] !== (string) $item['question_id']) {
                            $raw = $this->findById($item['source'] === 'CANONICAL' ? $canonical : $proposals, (string) $item['question_id'], (string) $item['source']);
                            if (!is_array($raw)) throw new RuntimeException('QUESTION_ID_CHANGED_DURING_RUN');
                            $normalized = $this->normalizeQuestion($raw, (string) $item['source']);
                            $currentFingerprint = $this->fingerprint($raw, (string) $item['source']);
                        }
                        $result = $this->inspect($raw, $normalized, $item, $currentFingerprint);
                        if ((int) ($item['source_duplicate_id_count'] ?? 0) > 1) {
                            $result['findings'][] = $this->finding($normalized, $item, 'DUPLICATE_QUESTION_ID', 'STRUCTURAL_INTEGRITY', 'CRITICAL', 'AUTOMATED_CONFIRMED_DEFECT', 'Duplicate question ID', 'The canonical inventory contains this ID ' . (int) $item['source_duplicate_id_count'] . ' times.', 'Question IDs must uniquely identify one item for review and learner history.', true);
                            $result['automated_finding_ids'][] = $result['findings'][array_key_last($result['findings'])]['id'];
                            $result['confirmed_defect'] = true;
                        }
                        $old = $records[$item['audit_record_id']] ?? null;
                        $record = $this->makeAuditRecord($result, $item, $run, $old);
                        $records[$record['id']] = $record;
                        foreach ($result['findings'] as $candidate) {
                            $finding = $this->upsertFinding($candidate, $findings[$candidate['id']] ?? null, $currentFingerprint);
                            $findings[$finding['id']] = $finding;
                        }
                        $this->markMissingOldFindingsStale($findings, $item['audit_record_id'], array_column($result['findings'], 'id'), $currentFingerprint);
                        $items[$index]['data_status'] = 'DONE';
                        $items[$index]['content_fingerprint'] = $currentFingerprint;
                        $run['processed']++;
                    } catch (\Throwable $exception) {
                        $items[$index]['data_status'] = 'FAILED';
                        $items[$index]['failure'] = $this->text($exception->getMessage(), 180);
                        $run['failed']++;
                        $run['failure_reasons'][] = ['question_id' => (string) ($item['question_id'] ?? ''), 'reason' => $items[$index]['failure']];
                    }
                }
                $this->storage->replace(self::RECORDS, array_values($records));
                $this->storage->replace(self::FINDINGS, array_values($findings));
                $this->findingCache = null;
                // The queue status is the durable checkpoint: persist it only
                // after the corresponding audit records and findings.
                $this->storage->replace(self::ITEMS, array_values($items));
                $run['stage'] = 'STRUCTURAL_AND_QUALITY_CHECKS';
                $run['last_checkpoint_at'] = gmdate(DATE_ATOM);
                $this->upsert(self::RUNS, $run);
                return $this->runProgress($run);
            }
            $duplicatePending = [];
            foreach ($items as $index => $item) {
                if (is_array($item) && ($item['run_id'] ?? '') === ($run['run_id'] ?? '') && ($item['duplicate_status'] ?? '') === 'PENDING' && ($item['data_status'] ?? '') === 'DONE') {
                    $duplicatePending[$index] = $item;
                    if (count($duplicatePending) >= max(100, min(1000, $limit * 2))) break;
                }
            }
            if ($duplicatePending !== []) {
                $records = $this->indexById($this->storage->all(self::RECORDS));
                $findings = $this->indexById($this->storage->all(self::FINDINGS));
                $runRecordIds = array_fill_keys(array_map(static fn(array $item): string => (string) $item['audit_record_id'], array_filter($items, static fn(mixed $item): bool => is_array($item) && ($item['run_id'] ?? '') === ($run['run_id'] ?? '') && ($item['data_status'] ?? '') === 'DONE')), true);
                $duplicateIndex = $this->duplicateIndex($records, $runRecordIds);
                foreach ($duplicatePending as $index => $item) {
                    $record = $records[$item['audit_record_id']] ?? null;
                    if (is_array($record)) {
                        foreach ($this->duplicateFindingsFor($record, $duplicateIndex, $records) as $candidate) {
                            $finding = $this->upsertFinding($candidate, $findings[$candidate['id']] ?? null, (string) $record['content_fingerprint']);
                            $findings[$finding['id']] = $finding;
                            $record['automated_findings'] = array_values(array_unique(array_merge((array) ($record['automated_findings'] ?? []), [$finding['id']])));
                        }
                        $coverageChecks = is_array($record['coverage_checks'] ?? null) ? $record['coverage_checks'] : [];
                        foreach ($coverageChecks as &$check) {
                            if (is_array($check) && ($check['check'] ?? '') === 'DUPLICATE_SIMILARITY') {
                                $check['status'] = 'CHECKED';
                                $check['reason'] = 'Exact, reordered-choice, repeated-explanation, and bounded near-duplicate candidate grouping completed; all similarity candidates still require human interpretation.';
                            }
                        }
                        unset($check);
                        $record['coverage_checks'] = $coverageChecks;
                        $record['duplicate_check_status'] = 'CHECKED';
                        $records[$record['id']] = $record;
                    }
                    $items[$index]['duplicate_status'] = 'DONE';
                    $run['duplicate_processed']++;
                }
                $this->storage->replace(self::RECORDS, array_values($records));
                $this->storage->replace(self::FINDINGS, array_values($findings));
                $this->findingCache = null;
                $this->storage->replace(self::ITEMS, array_values($items));
                $run['stage'] = 'DUPLICATE_AND_SIMILARITY_CHECKS';
                $run['last_checkpoint_at'] = gmdate(DATE_ATOM);
                $this->upsert(self::RUNS, $run);
                return $this->runProgress($run);
            }
            $done = 0;
            foreach ($items as $item) if (is_array($item) && ($item['run_id'] ?? '') === ($run['run_id'] ?? '') && in_array($item['data_status'] ?? '', ['DONE', 'FAILED'], true)) $done++;
            if ($done !== (int) ($run['scope_total'] ?? 0)) {
                $run['status'] = 'FAILED_RECONCILIATION';
                $run['failure_reasons'][] = ['question_id' => '', 'reason' => 'PROCESSED_COUNT_DID_NOT_RECONCILE'];
            } else {
                $current = $this->inventory();
                if ($current['inventory_fingerprint'] !== ($run['inventory_fingerprint'] ?? '')) {
                    $run['status'] = 'COMPLETED_WITH_SOURCE_CHANGES';
                    $run['failure_reasons'][] = ['question_id' => '', 'reason' => 'SOURCE_INVENTORY_CHANGED_DURING_RUN'];
                } else {
                    $run['status'] = $run['failed'] > 0 ? 'COMPLETED_WITH_FAILURES' : 'COMPLETED';
                }
            }
            $run['stage'] = 'COMPLETE';
            $run['completed_at'] = gmdate(DATE_ATOM);
            $run['last_checkpoint_at'] = gmdate(DATE_ATOM);
            $this->upsert(self::RUNS, $run);
            $historyRun = $run;
            $historyRun['id'] = (string) $run['run_id'];
            $this->upsert(self::RUNS, $historyRun);
            return $this->runProgress($run);
        });
    }

    public function cancelRun(): array
    {
        return $this->withLock(function (): array {
            $run = $this->currentRun();
            if (!is_array($run) || ($run['status'] ?? '') !== 'RUNNING') throw new RuntimeException('NO_ACTIVE_AUDIT_RUN');
            $run['status'] = 'CANCELLED';
            $run['cancelled_at'] = gmdate(DATE_ATOM);
            $run['completed_at'] = null;
            $run['last_checkpoint_at'] = gmdate(DATE_ATOM);
            $this->upsert(self::RUNS, $run);
            return $this->runProgress($run);
        });
    }

    /** @param list<array<string,mixed>> $items @return array{0:list<array<string,mixed>>,1:array<int,array<string,mixed>>} */
    private function rawRecordsForBatch(array $items): array
    {
        $canonical = [];
        $canonicalItemsById = [];
        $canonicalFallbackIndexes = [];
        $needsProposals = false;
        foreach ($items as $item) {
            if (($item['source'] ?? '') === 'CANONICAL') {
                $questionId = (string) ($item['question_id'] ?? '');
                if ($questionId === '') $canonicalFallbackIndexes[(int) ($item['source_index'] ?? 0)] = true;
                else $canonicalItemsById[$questionId][] = $item;
            } elseif (($item['source'] ?? '') === 'PENDING_PROPOSAL') $needsProposals = true;
        }
        if ($canonicalItemsById !== [] || $canonicalFallbackIndexes !== []) {
            // Scan the canonical collection once per request and retain only
            // the requested rows. Calling where() once per ID rescans the
            // complete question bank for every item in a batch.
            $sourceRows = array_values(array_filter($this->storage->all('questions'), 'is_array'));
            $matchesById = [];
            if ($canonicalItemsById !== []) {
                $wantedIds = array_fill_keys(array_keys($canonicalItemsById), true);
                foreach ($sourceRows as $row) {
                    $rowId = is_scalar($row['id'] ?? null) ? (string) $row['id'] : '';
                    if ($rowId !== '' && isset($wantedIds[$rowId])) $matchesById[$rowId][] = $row;
                }
            }
            foreach ($canonicalItemsById as $questionId => $batchItems) {
                $matches = $matchesById[(string) $questionId] ?? [];
                foreach ($batchItems as $item) {
                    $ordinal = 0;
                    if (preg_match('/#DUPLICATE:(\d+)$/', (string) ($item['question_key'] ?? ''), $duplicate) === 1) $ordinal = max(0, (int) $duplicate[1] - 1);
                    if (is_array($matches[$ordinal] ?? null)) $canonical[(int) $item['source_index']] = $matches[$ordinal];
                }
            }
            foreach (array_keys($canonicalFallbackIndexes) as $sourceIndex) if (is_array($sourceRows[$sourceIndex] ?? null)) $canonical[$sourceIndex] = $sourceRows[$sourceIndex];
        }
        $proposals = [];
        if ($needsProposals) {
            $sourceProposals = array_values(array_filter(AcademicReviewProposalService::all(), 'is_array'));
            $workflowService = new AcademicReviewWorkflowService($this->storage, $sourceProposals);
            foreach ($sourceProposals as $index => $raw) {
                $proposalId = (string) ($raw['id'] ?? '');
                $workflow = $workflowService->record($proposalId);
                $revisions = array_values(array_filter((array) ($workflow['revisions'] ?? []), 'is_array'));
                $latest = $revisions === [] ? null : $revisions[array_key_last($revisions)];
                if (is_array($latest['proposed_question'] ?? null)) $raw['proposed_question'] = $latest['proposed_question'];
                $raw['_audit_workflow_state'] = strtoupper((string) ($workflow['state'] ?? 'PENDING_REVIEW'));
                $raw['_audit_revision_count'] = count($revisions);
                $raw['_audit_current_revision_number'] = is_array($latest) ? (int) ($latest['revision_number'] ?? count($revisions)) : 0;
                $proposals[$index] = $raw;
            }
        }
        return [$canonical, $proposals];
    }

    /** @return array<string,mixed> */
    public function findingsPage(array $input): array
    {
        $perPage = filter_var($input['per_page'] ?? self::PAGE_SIZE, FILTER_VALIDATE_INT) ?: self::PAGE_SIZE;
        $perPage = max(10, min(self::MAX_PAGE_SIZE, $perPage));
        $page = max(1, (int) (filter_var($input['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1));
        $sort = strtoupper($this->text($input['sort'] ?? 'PRIORITY', 24));
        if (!in_array($sort, ['PRIORITY', 'AGE', 'BOARD', 'SUBJECT', 'SEVERITY'], true)) $sort = 'PRIORITY';
        $filters = [];
        foreach (['board', 'subject', 'topic', 'question_id', 'severity', 'category', 'status', 'queue', 'review_status', 'review_category', 'source_status', 'classification', 'approval_state', 'duplicate_group', 'assigned_reviewer', 'date_from', 'date_to', 'search'] as $key) $filters[$key] = $this->text($input[$key] ?? '', $key === 'search' ? 140 : 120);
        if (!array_key_exists('status', $input)) $filters['status'] = 'OPEN';
        $filters['queue'] = strtoupper($filters['queue']);
        if (!in_array($filters['queue'], ['PRIORITY', 'DEFECTS', 'SOURCE_TASKS', 'UNVERIFIED', 'DUPLICATES', 'EDITORIAL', 'COVERAGE', 'HISTORICAL', 'ALL'], true)) $filters['queue'] = 'PRIORITY';
        $cacheSources = RepositorySnapshotCache::sourcePathsForCollections([self::FINDINGS, self::REVIEWS]);
        $cacheSources[] = __FILE__;
        $cacheable = in_array((string) (App::config('database', [])['driver'] ?? 'json'), ['json', 'sqlite'], true);
        $cacheVersion = self::RULE_VERSION . '-findings-page-v1';
        $cacheName = 'question-audit-findings-page-' . substr(hash('sha256', json_encode([$filters, $sort, $page, $perPage], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)), 0, 48);
        if ($cacheable) {
            $cached = RepositorySnapshotCache::load($cacheName, $cacheSources, $cacheVersion);
            if ($cached !== null) return $cached;
        }
        $rows = [];
        $reviews = $this->indexById($this->storage->all(self::REVIEWS));
        foreach ($this->allFindings() as $finding) {
            if (!is_array($finding)) continue;
            $review = $reviews[(string) ($finding['question_key'] ?? '')] ?? [];
            $row = $finding + [];
            $row['review_status'] = (string) ($review['review_status'] ?? 'NOT_REVIEWED');
            $row['review_category'] = (string) ($review['review_category'] ?? '');
            $row['assigned_reviewer'] = (string) ($review['assigned_reviewer'] ?? '');
            if (!$this->matchesFinding($row, $filters)) continue;
            $rows[] = $row;
        }
        $priority = ['CRITICAL' => 5, 'HIGH' => 4, 'MEDIUM' => 3, 'LOW' => 2, 'INFORMATIONAL' => 1];
        usort($rows, static function (array $a, array $b) use ($sort, $priority): int {
            if ($sort === 'AGE') return strcmp((string) ($a['detected_at'] ?? ''), (string) ($b['detected_at'] ?? ''));
            if ($sort === 'BOARD') return strcmp((string) ($a['board_id'] ?? ''), (string) ($b['board_id'] ?? ''));
            if ($sort === 'SUBJECT') return strcmp((string) ($a['subject_id'] ?? ''), (string) ($b['subject_id'] ?? ''));
            $severity = ($priority[$b['severity'] ?? 'INFORMATIONAL'] ?? 0) <=> ($priority[$a['severity'] ?? 'INFORMATIONAL'] ?? 0);
            return $severity !== 0 ? $severity : strcmp((string) ($a['detected_at'] ?? ''), (string) ($b['detected_at'] ?? ''));
        });
        $total = count($rows);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $result = ['items' => array_slice($rows, ($page - 1) * $perPage, $perPage), 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => $perPage, 'filters' => $filters, 'sort' => $sort];
        if ($cacheable) RepositorySnapshotCache::store($cacheName, $cacheSources, $cacheVersion, $result, 'question-audit-findings-page-');
        return $result;
    }

    /** @return array<string,mixed> */
    public function questionsPage(array $input = []): array
    {
        $page = max(1, (int) (filter_var($input['question_page'] ?? 1, FILTER_VALIDATE_INT) ?: 1));
        $perPage = max(10, min(self::MAX_PAGE_SIZE, (int) (filter_var($input['question_per_page'] ?? 50, FILTER_VALIDATE_INT) ?: 50)));
        $verificationState = strtoupper($this->text($input['verification_state'] ?? '', 80));
        $allowedStates = ['AUTOMATED_CONFIRMED_DEFECT', 'HEURISTIC_REVIEW_CUE', 'SOURCE_VERIFICATION_REQUIRED', 'SOURCE_CHECK_COMPLETED', 'QUALIFIED_REVIEW_REQUIRED', 'HUMAN_VERIFIED', 'NO_AUTOMATED_FINDING', 'NOT_AUDITED', 'STALE'];
        if (!in_array($verificationState, $allowedStates, true)) $verificationState = '';
        $filters = [
            'board' => $this->text($input['question_board'] ?? '', 100),
            'subject' => $this->text($input['question_subject'] ?? '', 120),
            'approval_state' => $this->text($input['question_approval_state'] ?? '', 60),
            'question_id' => $this->text($input['question_id'] ?? '', 100),
            'search' => $this->text($input['question_search'] ?? '', 140),
            'verification_state' => $verificationState,
        ];
        $inventory = $this->inventory();
        $records = $this->indexById($this->storage->all(self::RECORDS));
        $rows = [];
        foreach ($inventory['items'] as $item) {
            if ($filters['board'] !== '' && strcasecmp((string) $item['board_id'], $filters['board']) !== 0) continue;
            if ($filters['subject'] !== '' && strcasecmp((string) $item['subject_id'], $filters['subject']) !== 0) continue;
            if ($filters['approval_state'] !== '' && strcasecmp((string) $item['approval_state'], $filters['approval_state']) !== 0) continue;
            if ($filters['question_id'] !== '' && strcasecmp((string) $item['question_id'], $filters['question_id']) !== 0) continue;
            if ($filters['search'] !== '' && mb_stripos(mb_strtolower(implode(' ', [(string) $item['question_id'], (string) $item['board_id'], (string) $item['subject_id'], (string) $item['topic_id']])), mb_strtolower($filters['search'])) === false) continue;
            $record = $records[(string) $item['audit_record_id']] ?? null;
            $current = is_array($record) && ($record['audit_status'] ?? '') === 'CURRENT'
                && ($record['audit_version'] ?? '') === self::RULE_VERSION
                && ($record['content_fingerprint'] ?? '') === $item['content_fingerprint'];
            $states = [];
            if (!$current) $states[] = is_array($record) ? 'STALE' : 'NOT_AUDITED';
            else {
                if (!empty($record['confirmed_defect'])) $states[] = 'AUTOMATED_CONFIRMED_DEFECT';
                if (!empty($record['quality_cue'])) $states[] = 'HEURISTIC_REVIEW_CUE';
                if (($record['source_verification_status'] ?? '') === 'SOURCE_VERIFICATION_REQUIRED') $states[] = 'SOURCE_VERIFICATION_REQUIRED';
                if (($record['source_verification_status'] ?? '') === 'HUMAN_VERIFIED') $states[] = 'SOURCE_CHECK_COMPLETED';
                if (($record['academic_verification_status'] ?? '') === 'QUALIFIED_REVIEW_REQUIRED') $states[] = 'QUALIFIED_REVIEW_REQUIRED';
                if (!empty($record['human_verified'])) $states[] = 'HUMAN_VERIFIED';
                if (empty($record['automated_findings'])) $states[] = 'NO_AUTOMATED_FINDING';
            }
            if ($filters['verification_state'] !== '' && !in_array($filters['verification_state'], $states, true)) continue;
            $rows[] = [
                'question_id' => (string) $item['question_id'], 'question_key' => (string) $item['question_key'],
                'source' => (string) $item['source'], 'board_id' => (string) $item['board_id'],
                'subject_id' => (string) $item['subject_id'], 'topic_id' => (string) $item['topic_id'],
                'approval_state' => (string) $item['approval_state'], 'workflow_state' => (string) ($item['workflow_state'] ?? ''),
                'proposal_revision_count' => (int) ($item['proposal_revision_count'] ?? 0),
                'audit_status' => $current ? 'CURRENT' : (is_array($record) ? 'STALE' : 'NOT_AUDITED'),
                'verification_states' => $states, 'finding_count' => count((array) ($record['finding_ids'] ?? [])),
            ];
        }
        usort($rows, static fn(array $a, array $b): int => [$a['board_id'], $a['subject_id'], $a['question_id'], $a['source']] <=> [$b['board_id'], $b['subject_id'], $b['question_id'], $b['source']]);
        $total = count($rows);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        return ['items' => array_slice($rows, ($page - 1) * $perPage, $perPage), 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => $perPage, 'filters' => $filters];
    }

    /** @return array{boards:array<string,string>,subjects:list<string>,topics:list<string>} */
    public function catalog(): array
    {
        $summary = $this->summary();
        if (is_array($summary['catalog'] ?? null)) return $summary['catalog'];
        $inventory = $this->inventory();
        return $this->catalogFromItems($inventory['items']);
    }

    /** @param list<array<string,mixed>> $items @return array{boards:array<string,string>,subjects:list<string>,topics:list<string>} */
    private function catalogFromItems(array $items): array
    {
        $subjects = $topics = [];
        foreach ($items as $item) {
            if ($item['subject_id'] !== '') $subjects[$item['subject_id']] = true;
            if ($item['topic_id'] !== '') $topics[$item['topic_id']] = true;
        }
        $subjects = array_keys($subjects);
        $topics = array_keys($topics);
        sort($subjects, SORT_NATURAL | SORT_FLAG_CASE);
        sort($topics, SORT_NATURAL | SORT_FLAG_CASE);
        $boards = [];
        foreach (self::BOARD_LABELS as $id => $label) $boards[$id] = $label;
        return ['boards' => $boards, 'subjects' => $subjects, 'topics' => $topics];
    }

    /** @return list<array<string,mixed>> */
    public function findingsForExport(array $input, array $ids = []): array
    {
        return iterator_to_array($this->iterateFindingsForExport($input, $ids), false);
    }

    /** @return \Generator<int,array<string,mixed>> */
    public function iterateFindingsForExport(array $input, array $ids = []): \Generator
    {
        $wanted = array_fill_keys(array_slice(array_values(array_unique(array_map('strval', $ids))), 0, 500), true);
        $filters = [];
        foreach (['board', 'subject', 'topic', 'question_id', 'severity', 'category', 'status', 'queue', 'review_status', 'review_category', 'source_status', 'classification', 'approval_state', 'duplicate_group', 'assigned_reviewer', 'date_from', 'date_to', 'search'] as $key) $filters[$key] = $this->text($input[$key] ?? '', $key === 'search' ? 140 : 120);
        $filters['queue'] = $filters['queue'] === '' ? 'ALL' : strtoupper($filters['queue']);
        $reviews = $this->indexById($this->storage->all(self::REVIEWS));
        $proposalStatus = $this->proposalStatusesByQuestion();
        foreach ($this->allFindings() as $finding) {
            if (!is_array($finding) || ($wanted !== []
                && !isset($wanted[(string) ($finding['id'] ?? '')])
                && !isset($wanted[(string) ($finding['question_id'] ?? '')])
                && !isset($wanted[(string) ($finding['question_key'] ?? '')])
                && !isset($wanted[(string) ($finding['source'] ?? '') . ':' . (string) ($finding['question_id'] ?? '')]))) continue;
            $review = $reviews[(string) ($finding['question_key'] ?? '')] ?? [];
            $finding['review_status'] = (string) ($review['review_status'] ?? 'NOT_REVIEWED');
            $finding['review_category'] = (string) ($review['review_category'] ?? '');
            $finding['assigned_reviewer'] = (string) ($review['assigned_reviewer'] ?? '');
            $finding['source_status'] = (string) ($review['source_status'] ?? '');
            $finding['proposal_status'] = $proposalStatus[(string) ($finding['question_id'] ?? '')] ?? 'NONE';
            if ($this->matchesFinding($finding, $filters)) yield $finding;
        }
    }

    /** @return array<string,mixed>|null */
    public function questionDetail(string $questionId, string $source = 'CANONICAL', string $questionKey = ''): ?array
    {
        $source = strtoupper($source) === 'PENDING_PROPOSAL' ? 'PENDING_PROPOSAL' : 'CANONICAL';
        $cacheSources = RepositorySnapshotCache::sourcePathsForCollections([
            'questions', 'sources', 'academic-correction-proposals', 'academic-proposal-workflow',
            self::RUNS, self::ITEMS, self::RECORDS, self::FINDINGS, self::REVIEWS,
        ]);
        $cacheName = 'question-audit-detail-' . substr(hash('sha256', $source . "\0" . trim($questionId) . "\0" . trim($questionKey)), 0, 48);
        $cacheVersion = self::RULE_VERSION . '-question-detail-v1';
        $cacheable = in_array((string) (App::config('database', [])['driver'] ?? 'json'), ['json', 'sqlite'], true);
        if ($cacheable) {
            $cachedDetail = RepositorySnapshotCache::load($cacheName, $cacheSources, $cacheVersion);
            if ($cachedDetail !== null) return $cachedDetail;
        }
        $selectedItem = null;
        $raw = null;
        $duplicateIdCount = 0;
        if ($source === 'CANONICAL') {
            $matches = [];
            foreach ($this->storage->where('questions', ['id' => trim($questionId)]) as $candidate) {
                if (is_array($candidate)) $matches[] = $candidate;
            }
            $duplicateIdCount = count($matches);
            foreach ($matches as $ordinal => $candidate) {
                $candidateKey = 'CANONICAL:' . trim($questionId);
                if ($duplicateIdCount > 1) $candidateKey .= '#DUPLICATE:' . ($ordinal + 1);
                if ($questionKey !== '' && $candidateKey !== $questionKey) continue;
                $raw = $candidate;
                $selectedItem = ['source' => 'CANONICAL', 'question_id' => trim($questionId), 'question_key' => $candidateKey];
                break;
            }
        } else {
            $inventory = $this->inventory(true);
            foreach ($inventory['items'] as $item) {
                if (($item['source'] ?? '') !== $source || (string) ($item['question_id'] ?? '') !== trim($questionId)) continue;
                if ($questionKey !== '' && ($item['question_key'] ?? '') !== $questionKey) continue;
                $selectedItem = $item;
                break;
            }
            if (is_array($selectedItem)) $raw = $inventory['proposal_records'][(int) $selectedItem['source_index']] ?? null;
            $duplicateIdCount = (int) ($inventory['duplicate_ids'][trim($questionId)] ?? 0);
        }
        if (!is_array($selectedItem)) return null;
        if (!is_array($raw)) return null;
        $normalized = $this->normalizeQuestion($raw, $source);
        $recordId = (string) $selectedItem['question_key'];
        $auditId = $this->auditRecordId($recordId);
        $auditRecord = $this->storage->find(self::RECORDS, $auditId);
        $relatedFindings = $this->storage->where(self::FINDINGS, ['question_key' => $recordId]);
        $related = [];
        $groups = [];
        foreach ($relatedFindings as $finding) {
            if (!is_array($finding)) continue;
            $group = (string) ($finding['duplicate_group'] ?? '');
            if ($group !== '') $groups[$group] = true;
        }
        if ($groups !== []) {
            foreach (array_keys($groups) as $group) {
                foreach ($this->storage->where(self::FINDINGS, ['duplicate_group' => $group]) as $peer) {
                    if (!is_array($peer)) continue;
                    $peerKey = (string) ($peer['question_key'] ?? '');
                    if ($peerKey !== '' && $peerKey !== $recordId) $related[$peerKey] = $peer;
                }
            }
        }
        $proposals = array_values(array_filter(AcademicReviewProposalService::all(), static fn(array $proposal): bool => (string) ($proposal['question_id'] ?? '') === $normalized['question_id']));
        $sourceRecords = [];
        foreach ((array) $normalized['source_ids'] as $sourceId) {
            if (is_array($this->sourceRecords()[$sourceId] ?? null)) $sourceRecords[] = $this->sourceRecords()[$sourceId];
        }
        $detail = [
            'raw' => $raw, 'question' => $normalized, 'question_key' => $recordId,
            'record' => is_array($auditRecord) ? $auditRecord : null,
            'findings' => $relatedFindings, 'related_questions' => array_values($related),
            'proposals' => $proposals,
            'source_records' => $sourceRecords,
            'review_state' => $this->storage->find(self::REVIEWS, $recordId) ?? [],
            'duplicate_id_count' => $duplicateIdCount,
            'source' => $source,
        ];
        if ($cacheable) RepositorySnapshotCache::store($cacheName, $cacheSources, $cacheVersion, $detail, 'question-audit-detail-');
        return $detail;
    }

    /** Reviewer state and reasoned decisions are stored separately from question content. */
    public function reviewAction(string $questionKey, string $action, string $actor, array $input): array
    {
        return $this->withLock(function () use ($questionKey, $action, $actor, $input): array {
        $action = strtoupper(trim($action));
        $reason = $this->text($input['reason'] ?? '', 1200);
        $record = $this->storage->find(self::RECORDS, $this->auditRecordId($questionKey));
        if (!is_array($record)) throw new RuntimeException('QUESTION_AUDIT_RECORD_NOT_FOUND');
        if (in_array($action, ['DISMISS', 'RESOLVE', 'REOPEN'], true) && $reason === '') throw new RuntimeException('REVIEW_JUSTIFICATION_REQUIRED');
        if ($action === 'NOTE' && $reason === '') throw new RuntimeException('REVIEW_NOTE_REQUIRED');
        $requiredCapability = $action === 'VERIFY_SOURCE' ? 'SOURCE_REVIEW' : 'REVIEW';
        if (in_array($action, ['DISMISS', 'RESOLVE', 'REOPEN', 'VERIFY_ACADEMICALLY', 'VERIFY_SOURCE', 'ASSIGN'], true)
            && ($actor === '' || !(new AcademicReviewerAuthorizationService($this->storage))->allows(
                $actor,
                (string) ($record['board_id'] ?? ''),
                (string) ($record['subject_id'] ?? ''),
                $requiredCapability
            ))) throw new RuntimeException('REVIEWER_NOT_AUTHORIZED');
        if ($action === 'VERIFY_SOURCE') {
            $title = $this->text($input['source_title'] ?? '', 240);
            $documentId = $this->text($input['document_id'] ?? '', 160);
            $url = $this->text($input['source_url'] ?? '', 500);
            $section = $this->text($input['source_section'] ?? '', 240);
            $edition = $this->text($input['source_edition'] ?? '', 120);
            $verifiedDate = $this->text($input['verification_date'] ?? '', 10);
            $outcome = strtoupper($this->text($input['verification_outcome'] ?? '', 30));
            $evidence = $this->text($input['source_evidence'] ?? '', 1600);
            $uncertainty = $this->text($input['remaining_uncertainty'] ?? '', 800);
            if ($title === '' && $documentId === '') throw new RuntimeException('SOURCE_TITLE_OR_DOCUMENT_ID_REQUIRED');
            if ($section === '' || $edition === '' || !in_array($outcome, ['SUPPORTS', 'CONTRADICTS', 'INCONCLUSIVE'], true)
                || mb_strlen($evidence) < 30 || mb_strlen($uncertainty) < 5) throw new RuntimeException('SOURCE_VERIFICATION_EVIDENCE_INCOMPLETE');
            if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $verifiedDate) !== 1
                || !checkdate((int) substr($verifiedDate, 5, 2), (int) substr($verifiedDate, 8, 2), (int) substr($verifiedDate, 0, 4))) throw new RuntimeException('SOURCE_VERIFICATION_DATE_INVALID');
            if ($url !== '' && (parse_url($url, PHP_URL_SCHEME) === null || !in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true))) throw new RuntimeException('SOURCE_URL_INVALID');
            $verification = [
                'id' => 'source-check-' . substr(hash('sha256', $questionKey . "\0" . ($record['content_fingerprint'] ?? '') . "\0" . $actor . "\0" . gmdate('c') . "\0" . random_bytes(8)), 0, 32),
                'question_key' => $questionKey, 'content_fingerprint' => (string) ($record['content_fingerprint'] ?? ''),
                'source_title' => $title, 'document_id' => $documentId, 'source_url' => $url,
                'section' => $section, 'edition_or_effective_date' => $edition,
                'verification_date' => $verifiedDate, 'outcome' => $outcome,
                'evidence' => $evidence, 'remaining_uncertainty' => $uncertainty,
                'reviewer_id' => $actor, 'recorded_at' => gmdate(DATE_ATOM),
            ];
            $review = $this->storage->find(self::REVIEWS, $questionKey) ?? ['id' => $questionKey, 'notes' => [], 'history' => []];
            $review['source_verifications'] = array_values(array_merge((array) ($review['source_verifications'] ?? []), [$verification]));
            $review['source_status'] = match ($outcome) {
                'SUPPORTS' => 'SOURCE_VERIFIED', 'CONTRADICTS' => 'SOURCE_CONTRADICTION_RECORDED', default => 'SOURCE_REVIEW_INCONCLUSIVE',
            };
            $review['history'][] = ['action' => $action, 'source_verification_id' => $verification['id'], 'outcome' => $outcome, 'reviewer_id' => $actor, 'at' => $verification['recorded_at']];
            $review['updated_at'] = $verification['recorded_at'];
            $record['source_verification'] = $verification;
            $record['source_verification_status'] = $outcome === 'INCONCLUSIVE' ? 'SOURCE_VERIFICATION_REQUIRED' : 'HUMAN_VERIFIED';
            $this->upsert(self::RECORDS, $record);
            $this->upsert(self::REVIEWS, $review);
            return $review;
        }
        if ($action === 'VERIFY_ACADEMICALLY') {
            $sourceBasis = $this->text($input['source_basis'] ?? '', 1200);
            if (mb_strlen($reason) < 30 || mb_strlen($sourceBasis) < 20) throw new RuntimeException('ACADEMIC_VERIFICATION_EVIDENCE_REQUIRED');
            $record['academic_verification_status'] = 'HUMAN_VERIFIED';
            $record['human_verified'] = true;
            $record['human_verification'] = [
                'reviewer_id' => $actor, 'verified_at' => gmdate(DATE_ATOM),
                'rationale' => $reason, 'source_basis' => $sourceBasis,
                'content_fingerprint' => (string) ($record['content_fingerprint'] ?? ''),
            ];
            $this->upsert(self::RECORDS, $record);
            foreach ($this->allFindings() as $finding) {
                if (!is_array($finding) || ($finding['question_key'] ?? '') !== $questionKey || ($finding['code'] ?? '') !== 'QUALIFIED_CONTENT_REVIEW') continue;
                if (!in_array($finding['status'] ?? '', ['OPEN', 'REOPENED'], true)) continue;
                $finding['status'] = 'RESOLVED';
                $finding['resolution'] = ['action' => 'VERIFY_ACADEMICALLY', 'reason' => $reason, 'source_basis' => $sourceBasis, 'actor' => $actor, 'at' => gmdate(DATE_ATOM)];
                $finding['history'][] = $finding['resolution'];
                $this->upsert(self::FINDINGS, $finding);
            }
            $review = $this->storage->find(self::REVIEWS, $questionKey) ?? ['id' => $questionKey, 'notes' => [], 'history' => []];
            $review['review_status'] = 'HUMAN_VERIFIED';
            $review['history'][] = ['action' => $action, 'reason' => $reason, 'source_basis' => $sourceBasis, 'actor' => $actor, 'at' => gmdate(DATE_ATOM)];
            $review['updated_at'] = gmdate(DATE_ATOM);
            $this->upsert(self::REVIEWS, $review);
            return $review;
        }
        $review = $this->storage->find(self::REVIEWS, $questionKey) ?? ['id' => $questionKey, 'review_status' => 'NOT_REVIEWED', 'notes' => [], 'history' => []];
        $now = gmdate(DATE_ATOM);
        if ($action === 'MARK_REVIEW') $review['review_status'] = 'QUALIFIED_REVIEW_REQUIRED';
        elseif ($action === 'REQUEST_SOURCE') $review['source_status'] = 'SOURCE_VERIFICATION_REQUIRED';
        elseif ($action === 'ASSIGN') {
            $assigned = $this->text($input['assigned_reviewer'] ?? '', 120);
            if ($assigned === '') throw new RuntimeException('REVIEWER_ID_REQUIRED');
            if (!(new AcademicReviewerAuthorizationService($this->storage))->allows(
                $assigned,
                (string) ($record['board_id'] ?? ''),
                (string) ($record['subject_id'] ?? ''),
                'REVIEW'
            )) throw new RuntimeException('ASSIGNED_REVIEWER_NOT_AUTHORIZED');
            $review['assigned_reviewer'] = $assigned;
        } elseif ($action === 'SET_REVIEW_CATEGORY') {
            $category = strtoupper($this->text($input['review_category'] ?? '', 60));
            if (!in_array($category, self::CATEGORIES, true)) throw new RuntimeException('REVIEW_CATEGORY_INVALID');
            $review['review_category'] = $category;
        } elseif ($action === 'NOTE') {
            $review['notes'][] = ['note' => $reason, 'actor' => $actor, 'created_at' => $now];
        } elseif (in_array($action, ['DISMISS', 'RESOLVE', 'REOPEN'], true)) {
            $findingId = $this->text($input['finding_id'] ?? '', 100);
            $finding = $this->storage->find(self::FINDINGS, $findingId);
            if (!is_array($finding) || ($finding['question_key'] ?? '') !== $questionKey) throw new RuntimeException('AUDIT_FINDING_NOT_FOUND');
            $allowed = match ($action) {
                'DISMISS' => ['OPEN', 'REOPENED', 'STALE'],
                'RESOLVE' => ['OPEN', 'REOPENED', 'STALE'],
                default => ['DISMISSED', 'RESOLVED'],
            };
            if (!in_array($finding['status'] ?? 'OPEN', $allowed, true)) throw new RuntimeException('AUDIT_FINDING_STATE_INVALID');
            $finding['status'] = match ($action) { 'DISMISS' => 'DISMISSED', 'RESOLVE' => 'RESOLVED', default => 'REOPENED' };
            $finding['resolution'] = ['action' => $action, 'reason' => $reason, 'actor' => $actor, 'at' => $now];
            $finding['history'][] = $finding['resolution'];
            $this->upsert(self::FINDINGS, $finding);
            if ($action === 'RESOLVE') $review['review_status'] = 'REVIEWED';
            if ($action === 'REOPEN') $review['review_status'] = 'QUALIFIED_REVIEW_REQUIRED';
        } else throw new RuntimeException('AUDIT_REVIEW_ACTION_INVALID');
        $review['history'][] = ['action' => $action, 'reason' => $reason, 'review_category' => $review['review_category'] ?? '', 'actor' => $actor, 'at' => $now];
        $review['updated_at'] = $now;
        $this->upsert(self::REVIEWS, $review);
        return $review;
        });
    }

    /**
     * Create a noncanonical correction proposal that enters the existing
     * AcademicReviewWorkflowService approval and separate-importer lifecycle.
     */
    public function createCorrectionProposal(string $questionId, string $actor, array $input): array
    {
        $inventory = $this->inventory(true);
        if (($inventory['duplicate_ids'][trim($questionId)] ?? 0) > 1) throw new RuntimeException('DUPLICATE_CANONICAL_ID_REQUIRES_TECHNICAL_REPAIR');
        $original = $this->findById($inventory['canonical_records'], trim($questionId), 'CANONICAL');
        if (!is_array($original)) throw new RuntimeException('CANONICAL_QUESTION_NOT_FOUND');
        $reason = $this->text($input['reason'] ?? '', 1200);
        if (mb_strlen($reason) < 20) throw new RuntimeException('CORRECTION_JUSTIFICATION_REQUIRED');
        foreach (AcademicReviewProposalService::all() as $existingProposal) {
            if (($existingProposal['proposal_kind'] ?? '') !== 'CORRECTION' || (string) ($existingProposal['question_id'] ?? '') !== (string) $questionId) continue;
            $workflow = $this->storage->find('academic-proposal-workflow', (string) ($existingProposal['id'] ?? ''));
            if (!in_array($workflow['state'] ?? 'PENDING_REVIEW', ['REJECTED', 'DEFERRED'], true)) throw new RuntimeException('OPEN_CORRECTION_PROPOSAL_EXISTS');
        }
        $stem = $this->text($input['stem'] ?? '', 10000);
        $answer = $this->text($input['answer'] ?? '', 2000);
        $explanation = $this->text($input['explanation'] ?? '', 12000);
        $choices = is_array($input['choices'] ?? null) ? array_values($input['choices']) : [];
        $choices = array_values(array_filter(array_map(fn(mixed $choice): string => $this->text($choice, 2000), $choices), static fn(string $choice): bool => $choice !== ''));
        if ($stem === '' || count($choices) < 2 || $answer === '' || $explanation === '') throw new RuntimeException('CORRECTION_CONTENT_REQUIRED');
        if (count($choices) !== count(array_unique(array_map([self::class, 'normalizeText'], $choices)))) throw new RuntimeException('CORRECTION_CHOICES_MUST_BE_UNIQUE');
        if (count(array_filter($choices, static fn(string $choice): bool => self::normalizeText($choice) === self::normalizeText($answer))) !== 1) throw new RuntimeException('CORRECTION_ANSWER_MUST_MATCH_ONE_CHOICE');
        $currentTaxonomy = is_array($original['taxonomy'] ?? null) ? $original['taxonomy'] : [];
        $boardId = strtolower(trim((string) ($currentTaxonomy['board_id'] ?? $original['board'] ?? '')));
        $subjectId = $this->text($input['subject_id'] ?? ($currentTaxonomy['subject_id'] ?? ''), 180);
        $topicId = $this->text($input['topic_id'] ?? ($currentTaxonomy['topic_id'] ?? ''), 180);
        if ($boardId === '' || $subjectId === '' || $topicId === '') throw new RuntimeException('CORRECTION_TAXONOMY_REQUIRED');
        $sourceValues = $input['source_ids'] ?? [];
        if (!is_array($sourceValues)) $sourceValues = [$sourceValues];
        $expandedSourceIds = [];
        foreach ($sourceValues as $sourceValue) foreach (explode(',', (string) $sourceValue) as $part) {
            $value = $this->text($part, 160);
            if ($value !== '') $expandedSourceIds[] = $value;
        }
        $sourceIds = array_values(array_unique($expandedSourceIds));
        $registry = $this->sourceRecords();
        $sourceEvidence = [];
        foreach ($sourceIds as $sourceId) {
            if (!is_array($registry[$sourceId] ?? null)) throw new RuntimeException('CORRECTION_SOURCE_NOT_REGISTERED:' . $sourceId);
            $sourceEvidence[] = [
                'source_id' => $sourceId,
                'source_record_snapshot' => $registry[$sourceId],
                'source_evidence_status' => 'REVIEW_REQUIRED',
                'limitations' => ['Added to a correction proposal; no source content or claim support has been verified by the audit.'],
                'review_required' => true,
            ];
        }
        $id = 'question-audit-correction-' . bin2hex(random_bytes(12));
        $proposal = [
            'id' => $id, 'proposal_id' => $id, 'proposal_kind' => 'CORRECTION',
            'question_id' => (string) $questionId, 'board_id' => $boardId,
            'subject_id' => $subjectId, 'domain_id' => (string) ($currentTaxonomy['domain_id'] ?? ''),
            'topic_id' => $topicId, 'concept_id' => (string) ($currentTaxonomy['concept_id'] ?? ''),
            'proposed_question' => [
                'stem' => $stem, 'choices' => $choices, 'proposed_answer' => $answer,
                'explanation' => $explanation, 'difficulty' => $this->text($input['difficulty'] ?? ($original['difficulty'] ?? 'medium'), 40),
            ],
            'original_question_snapshot' => $original,
            'original_question_fingerprint' => $this->fingerprint($original, 'CANONICAL'),
            'source_ids' => $sourceIds, 'source_evidence' => $sourceEvidence,
            'proposal_reason' => ['change_requested' => 'Correct an existing canonical question after independent review.', 'specific_claim_to_review' => $reason],
            'provenance' => ['original_source_branch' => 'question-audit-center', 'original_source_commit_sha' => ''],
            'created_by' => $actor, 'created_at' => gmdate(DATE_ATOM),
            'production_status' => 'NONCANONICAL_PENDING_REVIEW',
        ];
        $this->storage->create('academic-correction-proposals', $proposal);
        return $proposal;
    }

    public function fingerprintQuestion(array $question): string { return $this->fingerprint($question, 'CANONICAL'); }

    /** @return list<array<string,mixed>> */
    public function selectedFindings(array $ids): array
    {
        $wanted = array_fill_keys(array_slice(array_values(array_unique(array_map('strval', $ids))), 0, 500), true);
        return array_values(array_filter($this->allFindings(), static fn(mixed $row): bool => is_array($row) && isset($wanted[(string) ($row['id'] ?? '')])));
    }

    public function markQuestionStale(string $questionId): void
    {
        $key = 'CANONICAL:' . trim($questionId);
        $id = $this->auditRecordId($key);
        $record = $this->storage->find(self::RECORDS, $id);
        if (!is_array($record) || ($record['audit_status'] ?? '') === 'STALE') return;
        $record['audit_status'] = 'STALE';
        $record['stale_at'] = gmdate(DATE_ATOM);
        $this->upsert(self::RECORDS, $record);
        foreach ($this->allFindings() as $finding) {
            if (!is_array($finding) || ($finding['question_key'] ?? '') !== $key || in_array($finding['status'] ?? '', ['RESOLVED', 'DISMISSED'], true)) continue;
            $finding['stale_from_status'] = (string) ($finding['status'] ?? 'OPEN');
            $finding['stale_reason'] = 'MANUAL_RECHECK';
            $finding['status'] = 'STALE';
            $finding['stale_at'] = gmdate(DATE_ATOM);
            $this->upsert(self::FINDINGS, $finding);
        }
    }

    /** @return array<string,mixed> */
    public static function normalizeQuestion(array $raw, string $source): array
    {
        $proposal = strtoupper($source) === 'PENDING_PROPOSAL';
        $proposalContent = is_array($raw['proposed_question'] ?? null) ? $raw['proposed_question'] : [];
        $taxonomy = is_array($raw['taxonomy'] ?? null) ? $raw['taxonomy'] : [];
        $board = $proposal ? (string) ($raw['board_id'] ?? '') : (string) ($taxonomy['board_id'] ?? $raw['board'] ?? '');
        $subject = $proposal ? (string) ($raw['subject_id'] ?? '') : (string) ($taxonomy['subject_id'] ?? $raw['subject_id'] ?? '');
        $topic = $proposal ? (string) ($raw['topic_id'] ?? '') : (string) ($taxonomy['topic_id'] ?? $raw['topic_id'] ?? $raw['topic'] ?? '');
        $choices = $proposal ? ($proposalContent['choices'] ?? []) : ($raw['choices'] ?? $raw['options'] ?? []);
        $choices = is_array($choices) ? array_values($choices) : [];
        $normalizedChoices = [];
        foreach ($choices as $index => $choice) {
            if (is_array($choice)) $normalizedChoices[] = ['id' => (string) ($choice['id'] ?? $index), 'text' => (string) ($choice['text'] ?? $choice['label'] ?? ''), 'correct' => $choice['correct'] ?? null];
            else $normalizedChoices[] = ['id' => (string) $index, 'text' => is_scalar($choice) ? (string) $choice : '', 'correct' => null];
        }
        $questionId = (string) ($proposal ? ($raw['question_id'] ?? '') : ($raw['id'] ?? ''));
        return [
            'id' => $questionId,
            'question_id' => $questionId,
            'source' => $proposal ? 'PENDING_PROPOSAL' : 'CANONICAL',
            'question' => (string) ($proposal ? ($proposalContent['stem'] ?? '') : ($raw['question'] ?? $raw['stem'] ?? $raw['question_text'] ?? '')),
            'choices' => $normalizedChoices,
            'answer' => (string) ($proposal ? ($proposalContent['proposed_answer'] ?? '') : ($raw['answer'] ?? $raw['answer_key'] ?? $raw['correct_answer'] ?? '')),
            'explanation' => (string) ($proposal ? ($proposalContent['explanation'] ?? '') : ($raw['explanation'] ?? '')),
            'type' => strtolower((string) ($raw['type'] ?? $raw['question_type'] ?? 'multiple_choice')),
            'board_id' => strtolower(trim($board)), 'subject_id' => trim($subject), 'topic_id' => trim($topic),
            'taxonomy' => $taxonomy + ['domain_id' => (string) ($raw['domain_id'] ?? ''), 'concept_id' => (string) ($raw['concept_id'] ?? '')],
            'approval_state' => $proposal ? 'PENDING_PROPOSAL' : self::canonicalState($raw),
            'source_ids' => array_values(array_unique(array_map('strval', (array) ($proposal ? ($raw['source_ids'] ?? []) : ($raw['source_ids'] ?? []))))),
            'source_reference' => (string) ($raw['source'] ?? $raw['reference'] ?? ''),
            'references' => is_array($raw['references'] ?? null) ? $raw['references'] : [],
            'difficulty' => (string) (($proposal ? $proposalContent['difficulty'] ?? '' : $raw['difficulty'] ?? '')),
            'raw' => $raw,
        ];
    }

    private function inspect(array $raw, array $q, array $queueItem, string $fingerprint): array
    {
        $findings = [];
        $add = function (string $code, string $category, string $severity, string $classification, string $title, string $evidence, string $reason, bool $confirmed = false) use (&$findings, $q, $queueItem): void {
            $findings[] = $this->finding($q, $queueItem, $code, $category, $severity, $classification, $title, $evidence, $reason, $confirmed);
        };
        if (trim((string) $q['id']) === '') $add('MISSING_QUESTION_ID', 'STRUCTURAL_INTEGRITY', 'CRITICAL', 'AUTOMATED_CONFIRMED_DEFECT', 'Question ID is missing', 'The source record has no stable question ID.', 'A stable ID is required for review and question references.', true);
        $stem = trim((string) $q['question']);
        if ($stem === '') $add('MISSING_QUESTION_TEXT', 'STRUCTURAL_INTEGRITY', 'CRITICAL', 'AUTOMATED_CONFIRMED_DEFECT', 'Question text is missing', 'Question stem is empty.', 'The item cannot be presented or scored without a stem.', true);
        if (trim((string) ($q['difficulty'] ?? '')) === '') $add('MISSING_DIFFICULTY_METADATA', 'STRUCTURAL_INTEGRITY', 'LOW', 'AUTOMATED_CONFIRMED_DEFECT', 'Difficulty metadata is missing', 'No difficulty value is present.', 'Record the intended difficulty level for blueprint and learner planning.', true);
        elseif (!in_array(strtolower((string) $q['difficulty']), ['easy', 'medium', 'hard'], true)) $add('INVALID_DIFFICULTY_METADATA', 'STRUCTURAL_INTEGRITY', 'LOW', 'AUTOMATED_CONFIRMED_DEFECT', 'Difficulty value is not recognized', 'Stored difficulty: ' . $this->clip((string) $q['difficulty'], 50), 'Use a supported difficulty value or an explicitly governed alternative.', true);
        $choices = (array) $q['choices'];
        if ($choices === []) $add('MISSING_CHOICES', 'STRUCTURAL_INTEGRITY', 'CRITICAL', 'AUTOMATED_CONFIRMED_DEFECT', 'Choices are missing', 'The record contains no answer choices.', 'The stored question has no selectable answer options.', true);
        $choiceTexts = array_map(static fn(array $choice): string => self::normalizeChoiceText((string) ($choice['text'] ?? '')), $choices);
        if (count(array_filter($choiceTexts, static fn(string $text): bool => $text === '')) > 0) $add('EMPTY_CHOICE', 'STRUCTURAL_INTEGRITY', 'HIGH', 'AUTOMATED_CONFIRMED_DEFECT', 'A choice is empty', 'At least one choice has no text.', 'An empty option is not a usable response.', true);
        $nonEmptyChoices = array_values(array_filter($choiceTexts, static fn(string $text): bool => $text !== ''));
        if (count($nonEmptyChoices) !== count(array_unique($nonEmptyChoices))) $add('DUPLICATE_ANSWER_CHOICES', 'STRUCTURAL_INTEGRITY', 'HIGH', 'AUTOMATED_CONFIRMED_DEFECT', 'Duplicate answer choices', 'Two or more answer choices normalize to identical text.', 'Duplicate options can create ambiguous scoring.', true);
        $choiceIds = array_map(static fn(array $choice): string => self::normalizeText((string) ($choice['id'] ?? '')), $choices);
        $nonEmptyChoiceIds = array_values(array_filter($choiceIds, static fn(string $id): bool => $id !== ''));
        if (count($nonEmptyChoiceIds) !== count(array_unique($nonEmptyChoiceIds))) $add('DUPLICATE_CHOICE_IDS', 'STRUCTURAL_INTEGRITY', 'HIGH', 'AUTOMATED_CONFIRMED_DEFECT', 'Answer choice IDs are duplicated', 'Two or more answer choices use the same normalized option ID.', 'Choice IDs must be unique so answer keys resolve to one option.', true);
        $answer = trim((string) $q['answer']);
        $keyedIndex = $this->answerChoiceIndex($answer, $choices);
        $correctOptions = array_values(array_filter($choices, static fn(array $choice): bool => $choice['correct'] === true || $choice['correct'] === 1 || $choice['correct'] === 'true'));
        if ($answer === '' && $correctOptions === []) $add('INVALID_ANSWER_KEY', 'STRUCTURAL_INTEGRITY', 'CRITICAL', 'AUTOMATED_CONFIRMED_DEFECT', 'Answer key is missing', 'No answer value or correct-option marker is present.', 'The question cannot be scored consistently.', true);
        elseif ($answer !== '' && ($choices === [] || !$this->answerResolves($answer, $choices)) && $correctOptions === []) $add('INVALID_ANSWER_KEY', 'STRUCTURAL_INTEGRITY', 'CRITICAL', 'AUTOMATED_CONFIRMED_DEFECT', 'Answer key does not resolve to a choice', 'Stored answer: ' . $this->clip($answer, 100), 'The answer key must identify one of the stored choices.', true);
        if (count($correctOptions) > 1) $add('MULTIPLE_CORRECT_MARKERS', 'STRUCTURAL_INTEGRITY', 'HIGH', 'AUTOMATED_CONFIRMED_DEFECT', 'Multiple choices are marked correct', count($correctOptions) . ' options are marked correct.', 'The current single-answer question type supports one answer.', true);
        $normalizedAnswer = $keyedIndex !== null
            ? self::normalizeChoiceText((string) ($choices[$keyedIndex]['text'] ?? ''))
            : (count($correctOptions) === 1 ? self::normalizeChoiceText((string) ($correctOptions[0]['text'] ?? '')) : self::normalizeChoiceText($answer));
        $types = ['multiple_choice', 'multiple-choice', 'mcq', 'true_false', 'true-false', 'boolean'];
        if (!in_array((string) $q['type'], $types, true)) $add('INVALID_QUESTION_TYPE', 'STRUCTURAL_INTEGRITY', 'MEDIUM', 'AUTOMATED_CONFIRMED_DEFECT', 'Question type is not recognized', 'Stored type: ' . $this->clip((string) $q['type'], 60), 'The audit recognizes only currently supported multiple choice and true/false forms.', true);
        if (!isset(self::BOARD_LABELS[$q['board_id']])) $add('INVALID_BOARD_MAPPING', 'ACADEMIC_SCOPE', 'HIGH', 'AUTOMATED_CONFIRMED_DEFECT', 'Board mapping is not recognized', 'Stored board: ' . $this->clip((string) $q['board_id'], 80), 'Board ID is not one of the ten registered BoardPrep examination codes.', true);
        if (trim((string) $q['subject_id']) === '') $add('MISSING_SUBJECT_MAPPING', 'ACADEMIC_SCOPE', 'HIGH', 'AUTOMATED_CONFIRMED_DEFECT', 'Subject mapping is missing', 'No subject ID is present.', 'Subject mapping is required for scoped academic review.', true);
        elseif (!TaxonomyStorageService::hasBoardSubject((string) $q['board_id'], (string) $q['subject_id'])) $add('SUBJECT_MAPPING_REVIEW', 'ACADEMIC_SCOPE', 'MEDIUM', 'QUALIFIED_REVIEW_REQUIRED', 'Board and subject mapping needs review', 'Stored mapping: ' . $q['board_id'] . ' / ' . $q['subject_id'], 'A reviewer should confirm the subject assignment against the current examination blueprint. Registry validation is not conclusive for every historic taxonomy record.');
        if (trim((string) $q['topic_id']) === '') $add('MISSING_TOPIC_MAPPING', 'ACADEMIC_SCOPE', 'MEDIUM', 'QUALIFIED_REVIEW_REQUIRED', 'Topic mapping needs review', 'No topic ID is present.', 'A qualified reviewer must confirm topic placement and competency alignment.');
        elseif (TaxonomyStorageService::find('taxonomy/topics', (string) $q['topic_id']) === null) $add('TOPIC_MAPPING_REVIEW', 'ACADEMIC_SCOPE', 'MEDIUM', 'QUALIFIED_REVIEW_REQUIRED', 'Topic mapping needs review', 'Stored topic: ' . $this->clip((string) $q['topic_id'], 100), 'The topic was not found in the currently registered topic catalog; a qualified reviewer must verify it.');
        $explanation = trim((string) $q['explanation']);
        if ($explanation === '') $add('MISSING_EXPLANATION', 'ANSWER_EXPLANATION', 'MEDIUM', 'AUTOMATED_CONFIRMED_DEFECT', 'Explanation is missing', 'Explanation text is empty.', 'Learners and reviewers need an explanation to inspect the reasoning.', true);
        elseif ($answer !== '' && self::normalizeChoiceText($explanation) === self::normalizeChoiceText($answer)) $add('EXPLANATION_REPEATS_ANSWER', 'ANSWER_EXPLANATION', 'LOW', 'HEURISTIC_REVIEW_CUE', 'Explanation only repeats the answer', $this->clip($explanation, 160), 'The explanation contains no additional reasoning according to normalized text comparison.');
        $leakPhrase = $keyedIndex !== null ? (string) ($choices[$keyedIndex]['text'] ?? '') : $answer;
        $normalizedLeakPhrase = self::normalizeChoiceText($leakPhrase);
        if (mb_strlen($normalizedLeakPhrase) >= 4 && $stem !== '' && preg_match('/(?<![\p{L}\p{N}])' . preg_quote($normalizedLeakPhrase, '/') . '(?![\p{L}\p{N}])/iu', self::normalizeChoiceText($stem)) === 1) $add('POSSIBLE_ANSWER_LEAKAGE', 'QUESTION_QUALITY', 'MEDIUM', 'HEURISTIC_REVIEW_CUE', 'Possible answer leakage in the stem', 'The full keyed option text appears as a phrase in the question stem.', 'This phrase match is only a review cue; option wording may be repeated for context and does not prove the answer is exposed.');
        if ($stem !== '' && !str_contains($stem, '?') && preg_match('/\b(?:which|what|how|why|when|where|who|select|choose|identify|calculate|determine|find|state|explain|name|alin|ano|sino|kailan|saan|paano|bakit|piliin|tukuyin|kwentahin|kalkulahin)\b/iu', $stem) !== 1) $add('INCOMPLETE_STEM_REVIEW', 'QUESTION_QUALITY', 'LOW', 'HEURISTIC_REVIEW_CUE', 'Question stem may not state a clear task', $this->clip($stem, 180), 'Automated wording cues did not find a common interrogative, task verb, Filipino question cue, or question mark; inspect the full context before deciding.');
        if (preg_match('/\b(?:sometimes|often|usually|generally|as needed|if appropriate|somewhat|may vary)\b/i', $stem) === 1) $add('AMBIGUOUS_WORDING_CUE', 'QUESTION_QUALITY', 'MEDIUM', 'HEURISTIC_REVIEW_CUE', 'Wording may permit more than one interpretation', $this->clip($stem, 180), 'A broad qualifier can be appropriate in context; a reviewer should check whether the stem narrows the intended condition and answer.');
        if (preg_match('/\b(?:both|all)\s+(?:a\s+and\s+b|of the following)\b/i', $stem) === 1 && preg_match('/\b(?:neither|none)\b/i', $stem) === 1) $add('CONTRADICTORY_WORDING_CUE', 'QUESTION_QUALITY', 'MEDIUM', 'HEURISTIC_REVIEW_CUE', 'Potentially contradictory wording', $this->clip($stem, 180), 'A bounded phrase pattern found inclusive and exclusive wording together; a human must assess the actual meaning.');
        if ($stem !== '' && preg_match('/\b([\p{L}]{4,}(?:\s+[\p{L}]{4,}){1,4})\b[^.!?]{0,40}\b\1\b/iu', $stem) === 1) $add('REPEATED_STEM_PHRASE_CUE', 'QUESTION_QUALITY', 'LOW', 'HEURISTIC_REVIEW_CUE', 'A phrase may be unnecessarily repeated', 'A short phrase occurs more than once in the stem.', 'Repetition may be intentional for clarity; review for unnecessary duplication.');
        if (preg_match('/\b(?:NOT|EXCEPT|LEAST|FALSE)\b/i', $stem) === 1) $add('NEGATIVE_WORDING_REVIEW', 'QUESTION_QUALITY', 'LOW', 'HEURISTIC_REVIEW_CUE', 'Negative wording needs review', $this->clip($stem, 180), 'Negative wording can be missed by examinees; verify emphasis, clarity, and that the task is intentional.');
        if (preg_match('/\b(?:figure|diagram|image|table|chart|graph|illustration)\s+(?:above|below|shown|provided|following)\b/i', $stem) === 1 && empty($raw['image']) && empty($raw['image_url']) && empty($raw['table']) && empty($raw['content_blocks'])) $add('MISSING_REQUIRED_VISUAL', 'STRUCTURAL_INTEGRITY', 'HIGH', 'AUTOMATED_CONFIRMED_DEFECT', 'Question refers to a missing visual or table', 'Stem refers to a figure, diagram, image, chart, or table that is not present in the record.', 'The referenced question asset is absent from the stored question.', true);
        if (preg_match('/\b(?:passage|scenario|case study|data set|following information)\b/i', $stem) === 1 && mb_strlen($stem) < 90) $add('POSSIBLY_INCOMPLETE_CONTEXT', 'QUESTION_QUALITY', 'MEDIUM', 'HEURISTIC_REVIEW_CUE', 'Context may be incomplete', $this->clip($stem, 180), 'The wording references context that may not be included in this question record.');
        $mathDelimiters = [['$', '$'], ['\\(', '\\)'], ['\\[', '\\]']];
        foreach ($mathDelimiters as [$open, $close]) {
            if ($open === '$' && substr_count($stem, '$') % 2 !== 0) $add('MALFORMED_MATH_NOTATION', 'STRUCTURAL_INTEGRITY', 'MEDIUM', 'AUTOMATED_CONFIRMED_DEFECT', 'Mathematical notation delimiter is unmatched', 'An odd number of dollar delimiters appears in the stem.', 'Unmatched math delimiters can break display rendering.', true);
            elseif ($open !== '$' && substr_count($stem, $open) !== substr_count($stem, $close)) $add('MALFORMED_MATH_NOTATION', 'STRUCTURAL_INTEGRITY', 'MEDIUM', 'AUTOMATED_CONFIRMED_DEFECT', 'Mathematical notation delimiters do not match', $open . ' and ' . $close . ' counts differ.', 'Unmatched math delimiters can break display rendering.', true);
        }
        $currentnessSensitive = preg_match('/\b(?:202[0-9]|current|latest|recent|effective|regulation|standard|code|law|ordinance|irr|blueprint|exam program)\b/i', $stem . ' ' . $explanation) === 1;
        if ($currentnessSensitive) {
            $sourceIds = (array) $q['source_ids'];
            if ($sourceIds === [] && trim((string) $q['source_reference']) === '') $add('CURRENT_SOURCE_REQUIRED', 'SOURCE_EVIDENCE', 'MEDIUM', 'SOURCE_VERIFICATION_REQUIRED', 'Current authoritative source is required', 'The item includes time-sensitive or regulatory wording and has no source reference.', 'Verify the claim against the current authoritative source and record edition or effective date. No external verification was performed.');
            else $add('CURRENT_SOURCE_CURRENTNESS_REVIEW_REQUIRED', 'SOURCE_EVIDENCE', 'MEDIUM', 'SOURCE_VERIFICATION_REQUIRED', 'Current source edition or effective date needs verification', 'The item includes time-sensitive or regulatory wording; the audit did not verify the applicable edition or effective date.', 'Confirm the governing source is current for the question context and record its effective date or edition. No external verification was performed.');
        }
        $sources = $this->sourceIndex();
        foreach ((array) $q['source_ids'] as $sourceId) {
            if ($sourceId === '') continue;
            if (!isset($sources[$sourceId])) $add('BROKEN_SOURCE_REFERENCE', 'SOURCE_EVIDENCE', 'MEDIUM', 'SOURCE_VERIFICATION_REQUIRED', 'Source reference is not registered', 'Unresolved source ID: ' . $this->clip($sourceId, 100), 'Resolve the source record and confirm it supports the question claim.');
            else {
                $sourceRecord = $this->sourceRecords()[$sourceId] ?? [];
                if (trim((string) ($sourceRecord['edition'] ?? $sourceRecord['version'] ?? $sourceRecord['effective_date'] ?? $sourceRecord['publication_date'] ?? '')) === '') $add('SOURCE_EDITION_OR_DATE_MISSING', 'SOURCE_EVIDENCE', 'LOW', 'SOURCE_VERIFICATION_REQUIRED', 'Source edition or date is not recorded', 'Registered source ID ' . $this->clip($sourceId, 100) . ' has no explicit edition, version, publication date, or effective date.', 'Confirm source applicability and record the edition or effective date; registry presence alone does not verify the source.');
                $url = trim((string) ($sourceRecord['url'] ?? ''));
                if ($url !== '' && (parse_url($url, PHP_URL_SCHEME) === null || !in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true))) $add('SOURCE_URL_FORMAT_INVALID', 'SOURCE_EVIDENCE', 'MEDIUM', 'SOURCE_VERIFICATION_REQUIRED', 'Registered source URL has an unsupported format', 'Registered source has a non-HTTP URL value.', 'Correct the registered URL and confirm reachability separately; the audit did not open external links.');
            }
        }
        $reference = trim((string) $q['source_reference']);
        $unclearAuthorship = in_array(mb_strtolower($reference), ['boardprep-authored', 'boardprep authored', 'author', 'authored', 'manual', 'import', 'legacy', ''], true);
        if ((array) $q['source_ids'] === [] && ($reference === '' || $unclearAuthorship) && empty($q['references'])) $add('MISSING_SOURCE_REFERENCE', 'SOURCE_EVIDENCE', 'LOW', 'SOURCE_VERIFICATION_REQUIRED', 'Source traceability is missing or unclear', $reference === '' ? 'No source ID, citation, or source reference is present.' : 'The only source value is an authorship label without a supporting citation.', 'Record the original source or document that supports the item; this finding does not assert the answer is incorrect.');
        // A present reference that has not been opened is a question-level source
        // verification obligation, not an actionable defect finding.
        if ($answer !== '' && count($choices) >= 3) {
            $answerLength = mb_strlen($answer);
            $distractorLengths = array_map(static fn(array $choice): int => mb_strlen((string) $choice['text']), array_filter($choices, fn(array $choice): bool => self::normalizeChoiceText((string) $choice['text']) !== self::normalizeChoiceText($answer)));
            if ($distractorLengths !== [] && max($distractorLengths) > max(20, $answerLength * 4)) $add('DISTRACTOR_LENGTH_OUTLIER', 'QUESTION_QUALITY', 'LOW', 'HEURISTIC_REVIEW_CUE', 'A distractor has a strong length difference', 'At least one non-answer choice is more than four times the answer length.', 'Review for answer-length cues and implausible distractors.');
        }
        if ($keyedIndex !== null && $explanation !== '' && preg_match_all('/\b(?:option|choice|answer)\s+([A-H])\b/i', $explanation, $optionMentions) > 0) {
            $expectedLetter = chr(65 + $keyedIndex);
            $conflictingLetters = array_values(array_unique(array_filter(array_map('strtoupper', $optionMentions[1]), static fn(string $letter): bool => $letter !== $expectedLetter)));
            if ($conflictingLetters !== []) $add('ANSWER_EXPLANATION_CONFLICT_CUE', 'ANSWER_EXPLANATION', 'HIGH', 'HEURISTIC_REVIEW_CUE', 'Explanation may reference a different answer option', 'Keyed choice: ' . $expectedLetter . '; explanation mentions: ' . implode(', ', $conflictingLetters), 'This option-letter pattern does not prove the explanation is wrong; a reviewer should compare the complete explanation with the key.');
        }
        // Contrast and conclusion words alone do not establish a contradiction.
        // Keep the historical rule ID registered, but do not emit findings from
        // this low-specificity phrase co-occurrence.
        if ($stem !== '' && preg_match('/\s{2,}|\b(?:teh|recieve|seperate|occured|wich|thier)\b/i', $stem) === 1) $add('EDITORIAL_TEXT_CONCERN', 'QUESTION_QUALITY', 'LOW', 'HEURISTIC_REVIEW_CUE', 'Possible spelling or spacing issue', $this->clip($stem, 180), 'Automated spelling checks are limited; verify grammar and spelling manually.');
        if ($this->unitSet($stem . ' ' . $explanation . ' ' . implode(' ', array_column($choices, 'text'))) > 1) $add('INCONSISTENT_UNITS_REVIEW', 'ANSWER_EXPLANATION', 'MEDIUM', 'HEURISTIC_REVIEW_CUE', 'Units vary across the item', 'Several distinct unit symbols appear across the stem, choices, or explanation.', 'Check that units are intentionally converted and consistently applied.');
        $explanationResult = $this->explicitNumericResult($explanation);
        $keyedNumericAnswer = $this->numericScalar($answer, true);
        if (is_array($explanationResult) && is_array($keyedNumericAnswer)
            && $this->numericUnitsComparable($explanationResult['unit'], $keyedNumericAnswer['unit'])
            && abs($explanationResult['value'] - $keyedNumericAnswer['value']) > max(0.01, abs($keyedNumericAnswer['value']) * 0.01)) {
            $add('NUMERIC_EXPLANATION_MISMATCH_CUE', 'ANSWER_EXPLANATION', 'MEDIUM', 'HEURISTIC_REVIEW_CUE', 'Explicit final result differs from the keyed numeric answer', 'Explicit final result: ' . $explanationResult['raw'] . '; keyed answer: ' . $answer, 'This is a narrow text cue, not a calculation proof. Confirm units, rounding, and the actual calculation before treating it as an error.');
        }
        $calculationQuestion = $raw;
        if (strtoupper((string) ($queueItem['source'] ?? '')) === 'PENDING_PROPOSAL' && is_array($raw['proposed_question'] ?? null)) {
            $calculationQuestion = array_replace($calculationQuestion, $raw['proposed_question']);
        }
        $calculationQuestion['id'] = $q['id'];
        $calculationQuestion['status'] = 'active';
        $calculationQuestion['answer'] = $answer;
        $calculationQuestion['taxonomy'] = ['board_id' => $q['board_id']];
        $calculationContract = CalculationMetadataContract::inspect($calculationQuestion);
        if (!$calculationContract['valid']) $add('MISSING_CALCULATION_METADATA', 'STRUCTURAL_INTEGRITY', 'HIGH', 'AUTOMATED_CONFIRMED_DEFECT', 'Required calculation metadata is missing', $calculationContract['message'], 'The question explicitly requires a calculation record but contains neither a supported payload nor a recognized family label.', true);
        $numericAudit = NumericalAnswerConsistencyAudit::analyze([$calculationQuestion]);
        foreach ($numericAudit['findings'] as $numericFinding) {
            $hardDefect = ($numericFinding['class'] ?? '') === 'HARD_DEFECT';
            $add(
                (string) ($numericFinding['code'] ?? 'NUMERICAL_ANSWER_METADATA_DISAGREEMENT'),
                'ANSWER_EXPLANATION',
                'HIGH',
                $hardDefect ? 'AUTOMATED_CONFIRMED_DEFECT' : 'QUALIFIED_REVIEW_REQUIRED',
                $hardDefect ? 'Stored calculation metadata conflicts with a supported formula' : 'Numeric calculation and keyed answer need qualified review',
                (string) ($numericFinding['note'] ?? 'The structured numerical audit returned a finding without detail.'),
                $hardDefect ? 'The audit recomputed an explicitly supported formula and found a deterministic mismatch in the stored expected value.' : 'The supported formula and numeric answer differ, but the stated assumptions, units, and item context require qualified review before any correction.',
                $hardDefect
            );
        }
        $numericStatus = !$calculationContract['valid'] ? 'MISSING_REQUIRED_PAYLOAD'
            : (($numericAudit['metrics']['structured_payloads'] ?? 0) === 0
                ? (($calculationContract['form'] ?? '') === 'legacy_family' ? 'LEGACY_FAMILY_ONLY' : 'NOT_APPLICABLE')
                : ((($numericAudit['metrics']['unsupported'] ?? 0) > 0 && ($numericAudit['metrics']['recomputed'] ?? 0) === 0) ? 'UNSUPPORTED_MODEL' : 'CHECKED'));
        $mathDetected = preg_match('/\d|[=+−×÷]/u', $stem) === 1 || str_contains($stem, '\\(') || str_contains($stem, '\\[');
        $checks = [
            ['check' => 'STRUCTURAL_INTEGRITY', 'status' => 'CHECKED'],
            ['check' => 'QUESTION_QUALITY', 'status' => 'HEURISTIC_SCREENED', 'reason' => 'Automated text cues do not establish academic correctness.'],
            ['check' => 'ANSWER_EXPLANATION_CONSISTENCY', 'status' => 'CHECKED_WITH_LIMITS', 'reason' => 'No general semantic or factual proof is performed.'],
            ['check' => 'DUPLICATE_SIMILARITY', 'status' => 'PENDING_DUPLICATE_STAGE'],
            ['check' => 'ACADEMIC_SCOPE', 'status' => 'REQUIRES_QUALIFIED_REVIEW', 'reason' => 'Blueprint alignment and examination relevance require a qualified reviewer.'],
            ['check' => 'SOURCE_EVIDENCE', 'status' => 'SOURCE_VERIFICATION_REQUIRED', 'reason' => 'No source claim, source currentness, or reference reachability was externally verified by this audit.'],
            ['check' => 'MATH_NOTATION', 'status' => $mathDetected ? 'SCREENED' : 'NOT_APPLICABLE', 'reason' => $mathDetected ? '' : 'No mathematical notation or numeric expression was detected.'],
            ['check' => 'IMAGE_TABLE_REQUIREMENT', 'status' => preg_match('/\b(?:figure|diagram|image|table|chart|graph)\b/i', $stem) ? 'SCREENED' : 'NOT_APPLICABLE', 'reason' => preg_match('/\b(?:figure|diagram|image|table|chart|graph)\b/i', $stem) ? '' : 'The stem does not refer to a visual or table.'],
            ['check' => 'NUMERICAL_CALCULATION', 'status' => $numericStatus, 'evidence' => 'Structured payloads: ' . (int) ($numericAudit['metrics']['structured_payloads'] ?? 0) . '; recomputed: ' . (int) ($numericAudit['metrics']['recomputed'] ?? 0) . '; unsupported: ' . (int) ($numericAudit['metrics']['unsupported'] ?? 0) . '.', 'reason' => $numericStatus === 'UNSUPPORTED_MODEL' ? 'The formula family is outside the deliberately bounded deterministic calculator; no mathematical conclusion was inferred.' : ($numericStatus === 'LEGACY_FAMILY_ONLY' ? 'A legacy family label exists without a recomputable structured payload.' : '')],
        ];
        $studyCoverage = $this->studyCoverage((string) $q['board_id'], (string) $q['subject_id']);
        $checks[] = ['check' => 'STUDY_CONTENT_COVERAGE', 'status' => $studyCoverage['status'], 'evidence' => $studyCoverage['evidence'], 'reason' => 'Published study materials and lessons indicate supporting-content availability only; this does not measure quality or prove adequate coverage.'];
        if ($studyCoverage['status'] === 'NO_PUBLISHED_SUPPORTING_CONTENT') $add('THIN_STUDY_CONTENT_COVERAGE', 'COVERAGE_OBSERVATION', 'INFORMATIONAL', 'QUALIFIED_REVIEW_REQUIRED', 'Published study-content coverage is absent for this board and subject', $studyCoverage['evidence'], 'Review the historical study-content coverage concern and compare it with the current examination blueprint. A coverage gap does not prove any question is academically wrong.');
        // Lack of human academic verification remains an explicit record status,
        // not a question defect or one generic finding per inventoried item.
        foreach ($this->historicalFlags((string) $q['board_id'], (string) $q['question_id']) as $flag) {
            $findings[] = $this->finding($q, $queueItem, (string) $flag['code'], 'ACADEMIC_SCOPE', 'MEDIUM', 'QUALIFIED_REVIEW_REQUIRED', (string) $flag['code'], (string) $flag['attribution'], 'This historical concern remains open until a qualified reviewer records evidence and a decision.', false);
        }
        $exactQuestionHash = hash('sha256', self::normalizeText($stem) . "\0" . implode("\0", $choiceTexts));
        $normalizedChoiceHash = hash('sha256', self::normalizeText($stem) . "\0" . implode("\0", $this->sortStrings($choiceTexts)));
        $choiceOrderSignature = hash('sha256', implode("\0", $choiceTexts));
        $explanationHash = hash('sha256', self::normalizeText($explanation));
        $automatedIds = [];
        $confirmed = false;
        // No external source was verified by this automated pass. Store that
        // obligation on the question record; concrete source gaps stay findings.
        $sourceRequired = true;
        $qualityCue = false;
        foreach ($findings as $finding) {
            if (in_array($finding['classification'], ['AUTOMATED_CONFIRMED_DEFECT', 'HEURISTIC_REVIEW_CUE', 'SOURCE_VERIFICATION_REQUIRED'], true)) $automatedIds[] = $finding['id'];
            if ($finding['classification'] === 'AUTOMATED_CONFIRMED_DEFECT') $confirmed = true;
            if ($finding['classification'] === 'SOURCE_VERIFICATION_REQUIRED') $sourceRequired = true;
            if ($finding['classification'] === 'HEURISTIC_REVIEW_CUE') $qualityCue = true;
        }
        return [
            'question' => $q, 'fingerprint' => $fingerprint, 'findings' => $findings,
            'checks' => $checks, 'exact_question_hash' => $exactQuestionHash,
            'normalized_choice_hash' => $normalizedChoiceHash, 'choice_order_signature' => $choiceOrderSignature,
            'explanation_hash' => $explanationHash,
            'normalized_answer' => $normalizedAnswer,
            'automated_finding_ids' => $automatedIds, 'confirmed_defect' => $confirmed,
            'source_required' => $sourceRequired, 'quality_cue' => $qualityCue,
        ];
    }

    private function finding(array $q, array $item, string $code, string $category, string $severity, string $classification, string $title, string $evidence, string $reason, bool $confirmed): array
    {
        $relatedKey = (string) ($item['audit_record_id'] ?? '');
        $id = hash('sha256', $relatedKey . "\0" . $code . "\0" . $this->normalizeText($evidence));
        $severityReason = match (strtoupper($severity)) {
            'CRITICAL' => 'Critical priority: the recorded structure or scoring key may make this item unusable or score it incorrectly.',
            'HIGH' => 'High priority: the issue may affect scoring, explanation, required content, or a direct answer-key comparison.',
            'MEDIUM' => 'Medium priority: the item needs academic, source, mapping, or similarity review before relying on the flagged aspect.',
            'LOW' => 'Low priority: this is an editorial or metadata concern that does not by itself show the question is unusable.',
            default => 'Informational priority: this is a nonblocking coverage observation.',
        };
        if (in_array($classification, ['HEURISTIC_REVIEW_CUE', 'QUALIFIED_REVIEW_REQUIRED', 'SOURCE_VERIFICATION_REQUIRED'], true)) {
            $severityReason .= ' This is a review cue or verification requirement, not proof that the answer is wrong.';
        }
        return [
            'id' => $id, 'question_id' => (string) $q['question_id'],
            'question_key' => (string) ($item['question_key'] ?? ''),
            'audit_record_id' => $relatedKey, 'source' => (string) $q['source'],
            'board_id' => (string) $q['board_id'], 'subject_id' => (string) $q['subject_id'],
            'topic_id' => (string) $q['topic_id'], 'approval_state' => (string) $q['approval_state'],
            'category' => $category, 'code' => $code, 'severity' => $severity,
            'classification' => $classification, 'title' => $title,
            'evidence' => $this->clip($evidence, 420), 'reason' => $this->clip($reason, 500),
            'severity_reason' => $this->clip($severityReason, 320),
            'status' => 'OPEN', 'confirmed_defect' => $confirmed,
            'detected_at' => gmdate(DATE_ATOM), 'last_seen_at' => gmdate(DATE_ATOM),
            'content_fingerprint' => (string) ($item['content_fingerprint'] ?? ''),
            'audit_version' => self::RULE_VERSION,
        ];
    }

    private function makeAuditRecord(array $result, array $item, array $run, ?array $old): array
    {
        $q = $result['question'];
        $now = gmdate(DATE_ATOM);
        $history = is_array($old['history'] ?? null) ? $old['history'] : [];
        if (is_array($old)) $history[] = ['audit_version' => $old['audit_version'] ?? '', 'fingerprint' => $old['content_fingerprint'] ?? '', 'audited_at' => $old['audited_at'] ?? '', 'finding_ids' => $old['finding_ids'] ?? []];
        $sameContent = is_array($old) && ($old['content_fingerprint'] ?? '') === $result['fingerprint'];
        $humanVerified = $sameContent && !empty($old['human_verified']);
        $sourceVerification = $sameContent && is_array($old['source_verification'] ?? null) ? $old['source_verification'] : null;
        $sourceOutcome = strtoupper((string) ($sourceVerification['outcome'] ?? ''));
        $sourceStatus = in_array($sourceOutcome, ['SUPPORTS', 'CONTRADICTS'], true) ? 'HUMAN_VERIFIED' : 'SOURCE_VERIFICATION_REQUIRED';
        return [
            'id' => (string) $item['audit_record_id'], 'run_id' => (string) $run['run_id'],
            'question_id' => (string) $q['question_id'], 'question_key' => (string) $item['question_key'],
            'source' => (string) $q['source'], 'board_id' => (string) $q['board_id'],
            'subject_id' => (string) $q['subject_id'], 'topic_id' => (string) $q['topic_id'],
            'approval_state' => (string) $q['approval_state'], 'content_fingerprint' => (string) $result['fingerprint'],
            'audit_version' => self::RULE_VERSION, 'audit_status' => 'CURRENT',
            'audited_at' => $now, 'automated_findings' => $result['automated_finding_ids'],
            'finding_ids' => array_values(array_unique(array_column($result['findings'], 'id'))),
            'automated_status' => $result['automated_finding_ids'] === [] ? 'NO_AUTOMATED_FINDING' : 'FINDINGS_PRESENT',
            'confirmed_defect' => $result['confirmed_defect'], 'quality_cue' => $result['quality_cue'],
            'source_verification_status' => $sourceStatus,
            'source_verification' => $sourceVerification,
            'academic_verification_status' => $humanVerified ? 'HUMAN_VERIFIED' : 'QUALIFIED_REVIEW_REQUIRED',
            'human_verified' => $humanVerified,
            'human_verification' => $sameContent ? ($old['human_verification'] ?? null) : null,
            'coverage_checks' => $result['checks'], 'normalized_stem' => $this->normalizeText((string) $q['question']),
            'exact_question_hash' => $result['exact_question_hash'], 'normalized_choice_hash' => $result['normalized_choice_hash'],
            'choice_order_signature' => $result['choice_order_signature'],
            'explanation_hash' => $result['explanation_hash'], 'normalized_answer' => $result['normalized_answer'],
            'historical_review_flags' => $this->historicalFlags((string) $q['board_id'], (string) $q['question_id']),
            'history' => array_slice($history, -10), 'stale_at' => null,
        ];
    }

    private function upsertFinding(array $new, ?array $old, string $fingerprint): array
    {
        if (!is_array($old)) return $new + ['history' => []];
        $status = (string) ($old['status'] ?? 'OPEN');
        if (in_array($status, ['RESOLVED', 'DISMISSED'], true) && ($old['content_fingerprint'] ?? '') !== $fingerprint) {
            $old['history'][] = ['status' => $status, 'resolution' => $old['resolution'] ?? null, 'at' => gmdate(DATE_ATOM)];
            $status = 'REOPENED';
        } elseif ($status === 'STALE') {
            $contentChanged = ($old['content_fingerprint'] ?? '') !== $fingerprint || ($old['stale_reason'] ?? '') === 'CONTENT_CHANGED';
            if ($contentChanged) $status = 'REOPENED';
            else $status = in_array($old['stale_from_status'] ?? '', ['OPEN', 'REOPENED'], true) ? (string) $old['stale_from_status'] : 'OPEN';
        }
        $new['status'] = $status;
        $new['history'] = is_array($old['history'] ?? null) ? $old['history'] : [];
        if (isset($old['resolution'])) $new['resolution'] = $old['resolution'];
        if ($status === 'REOPENED') $new['reopened_at'] = (string) ($old['reopened_at'] ?? gmdate(DATE_ATOM));
        $new['detected_at'] = (string) ($old['detected_at'] ?? $new['detected_at']);
        $new['last_seen_at'] = gmdate(DATE_ATOM);
        $new['content_fingerprint'] = $fingerprint;
        unset($new['stale_from_status'], $new['stale_reason'], $new['stale_at']);
        return $new;
    }

    private function markMissingOldFindingsStale(array &$findings, string $recordId, array $foundIds, string $fingerprint): void
    {
        $found = array_fill_keys($foundIds, true);
        foreach ($findings as $id => &$finding) {
            if (!is_array($finding) || ($finding['audit_record_id'] ?? '') !== $recordId || isset($found[$id]) || in_array($finding['status'] ?? '', ['RESOLVED', 'DISMISSED'], true)) continue;
            if (($finding['content_fingerprint'] ?? '') !== $fingerprint) {
                $finding['stale_from_status'] = (string) ($finding['status'] ?? 'OPEN');
                $finding['stale_reason'] = 'CONTENT_CHANGED';
                $finding['status'] = 'STALE';
                $finding['stale_at'] = gmdate(DATE_ATOM);
            }
        }
        unset($finding);
    }

    /** @param array<string,array<string,mixed>> $records @param array<string,true> $runRecordIds */
    private function duplicateIndex(array $records, array $runRecordIds): array
    {
        $exact = $choice = $explanations = $tokens = $docFreq = $inverted = [];
        foreach ($records as $id => $record) {
            if (($record['audit_status'] ?? '') !== 'CURRENT' || ($record['audit_version'] ?? '') !== self::RULE_VERSION) continue;
            $exact[(string) ($record['exact_question_hash'] ?? '')][] = $id;
            $choice[(string) ($record['normalized_choice_hash'] ?? '')][] = $id;
            $explanations[(string) ($record['explanation_hash'] ?? '')][] = $id;
            $wordTokens = $this->tokenSet((string) ($record['normalized_stem'] ?? ''));
            $tokens[$id] = $wordTokens;
            foreach ($wordTokens as $token) {
                $docFreq[$token] = ($docFreq[$token] ?? 0) + 1;
                $inverted[$token][] = $id;
            }
        }
        return ['exact' => $exact, 'choice' => $choice, 'explanations' => $explanations, 'tokens' => $tokens, 'doc_freq' => $docFreq, 'inverted' => $inverted];
    }

    private function duplicateFindingsFor(array $record, array $index, array $records): array
    {
        $out = [];
        $id = (string) $record['id'];
        $q = ['question_id' => (string) $record['question_id'], 'source' => (string) $record['source'], 'board_id' => (string) $record['board_id'], 'subject_id' => (string) $record['subject_id'], 'topic_id' => (string) $record['topic_id'], 'approval_state' => (string) $record['approval_state']];
        $item = ['question_key' => (string) $record['question_key'], 'audit_record_id' => $id, 'content_fingerprint' => (string) $record['content_fingerprint']];
        foreach (['exact' => 'EXACT_DUPLICATE', 'choice' => 'REORDERED_CHOICE_DUPLICATE'] as $type => $code) {
            $hash = $type === 'exact' ? (string) ($record['exact_question_hash'] ?? '') : (string) ($record['normalized_choice_hash'] ?? '');
            $group = $index[$type][$hash] ?? [];
            $group = array_values(array_filter($group, static fn(string $peer): bool => $peer !== $id));
            if ($type === 'choice') {
                $order = (string) ($record['choice_order_signature'] ?? '');
                $group = array_values(array_filter($group, static fn(string $peer): bool => $order === '' || (string) ($records[$peer]['choice_order_signature'] ?? '') !== $order));
            }
            if ($group === []) continue;
            sort($group, SORT_STRING);
            $members = array_values(array_unique(array_merge([$id], $group)));
            sort($members, SORT_STRING);
            $groupId = hash('sha256', $code . ':' . implode('|', $members));
            $conflict = false;
            foreach ($group as $peerId) if (($records[$peerId]['normalized_answer'] ?? '') !== ($record['normalized_answer'] ?? '')) { $conflict = true; break; }
            $out[] = array_merge(
                $this->finding($q, $item, $conflict ? 'CONFLICTING_DUPLICATE_ANSWER' : $code, 'DUPLICATE_SIMILARITY', $conflict ? 'HIGH' : 'MEDIUM', $conflict ? 'QUALIFIED_REVIEW_REQUIRED' : 'HEURISTIC_REVIEW_CUE', $conflict ? 'Conflicting answers in a duplicate group' : 'Duplicate question candidate group', 'Related question IDs: ' . implode(', ', array_map(static fn(string $peerId): string => (string) ($records[$peerId]['question_id'] ?? ''), array_slice($group, 0, 20))), 'Identical normalized stems and choice sets can be legitimate shared concepts; qualified review must distinguish reuse from true duplicate items.', false),
                ['duplicate_group' => $groupId, 'related_question_keys' => array_values(array_map(static fn(string $peerId): string => (string) ($records[$peerId]['question_key'] ?? $peerId), array_slice($group, 0, 100)))]
            );
        }
        $explanationHash = (string) ($record['explanation_hash'] ?? '');
        $repeatGroup = $index['explanations'][$explanationHash] ?? [];
        $repeatGroup = array_values(array_filter($repeatGroup, static fn(string $peer): bool => $peer !== $id));
        if ($explanationHash !== hash('sha256', '') && $repeatGroup !== []) {
            $out[] = $this->finding($q, $item, 'REPEATED_EXPLANATION', 'DUPLICATE_SIMILARITY', 'LOW', 'HEURISTIC_REVIEW_CUE', 'Repeated explanation text', 'The same normalized explanation appears in ' . count($repeatGroup) . ' other audited record(s).', 'Shared explanations may be appropriate for shared concepts; inspect the questions before treating this as duplication.', false);
        }
        $ownTokens = $index['tokens'][$id] ?? [];
        $candidateIds = [];
        $usableTokens = array_values(array_filter($ownTokens, static fn(string $token): bool => $token !== '' && strlen($token) >= 5));
        usort($usableTokens, static fn(string $a, string $b): int => ($index['doc_freq'][$a] ?? 999999) <=> ($index['doc_freq'][$b] ?? 999999));
        foreach (array_slice($usableTokens, 0, 5) as $token) {
            if (($index['doc_freq'][$token] ?? 0) > 250) continue;
            foreach ($index['inverted'][$token] ?? [] as $candidateId) {
                if (($records[$candidateId]['normalized_stem'] ?? '') === ($record['normalized_stem'] ?? '')) continue;
                $candidateIds[$candidateId] = true;
                if (count($candidateIds) >= 160) break;
            }
            if (count($candidateIds) >= 160) break;
        }
        foreach (array_slice(array_keys($candidateIds), 0, 160) as $candidateId) {
            if (strcmp($id, (string) $candidateId) >= 0) continue;
            $peerTokens = $index['tokens'][$candidateId] ?? [];
            $intersection = count(array_intersect($ownTokens, $peerTokens));
            $union = count(array_unique(array_merge($ownTokens, $peerTokens)));
            if ($union < 5 || $intersection / $union < 0.82) continue;
            $peer = $records[$candidateId];
            $groupId = hash('sha256', 'NEAR:' . min($id, (string) $candidateId) . ':' . max($id, (string) $candidateId));
            $out[] = $this->finding($q, $item, 'NEAR_DUPLICATE_STEM', 'DUPLICATE_SIMILARITY', 'MEDIUM', 'HEURISTIC_REVIEW_CUE', 'Near-duplicate question stem candidate', 'Candidate question ID: ' . (string) $peer['question_id'] . '; token similarity: ' . number_format($intersection / $union, 2), 'Token similarity is only a candidate signal; the questions may assess a shared concept in distinct contexts.', false) + ['duplicate_group' => $groupId, 'related_question_keys' => [(string) ($peer['question_key'] ?? '')]];
        }
        return $out;
    }

    private function inventory(bool $withRecords = false): array
    {
        if ($this->inventoryCache !== null && (!$withRecords || isset($this->inventoryCache['canonical_records']))) return $this->inventoryCache;
        try {
            $canonical = array_values(array_filter($this->storage->all('questions'), 'is_array'));
            $proposals = array_values(array_filter(AcademicReviewProposalService::all(), 'is_array'));
            $items = [];
            $allIds = [];
            $canonicalNormalized = [];
            $proposalAuditRecords = [];
            foreach ($canonical as $raw) {
                $q = self::normalizeQuestion($raw, 'CANONICAL');
                $canonicalNormalized[] = $q;
                if ($q['question_id'] !== '') $allIds[$q['question_id']] = ($allIds[$q['question_id']] ?? 0) + 1;
            }
            $duplicateOrdinals = [];
            foreach ($canonical as $index => $raw) {
                $q = $canonicalNormalized[$index];
                $questionId = $q['question_id'];
                $baseKey = 'CANONICAL:' . ($questionId !== '' ? $questionId : 'missing-' . $index);
                if ($questionId !== '' && ($allIds[$questionId] ?? 0) > 1) {
                    $duplicateOrdinals[$questionId] = ($duplicateOrdinals[$questionId] ?? 0) + 1;
                    $key = $baseKey . '#DUPLICATE:' . $duplicateOrdinals[$questionId];
                } else {
                    $key = $baseKey;
                }
                $items[] = ['source' => 'CANONICAL', 'source_index' => $index, 'question_id' => $questionId, 'question_key' => $key, 'audit_record_id' => $this->auditRecordId($key), 'board_id' => $q['board_id'], 'subject_id' => $q['subject_id'], 'topic_id' => $q['topic_id'], 'approval_state' => $q['approval_state'], 'content_fingerprint' => $this->fingerprint($raw, 'CANONICAL')];
            }
            $proposalWorkflow = new AcademicReviewWorkflowService($this->storage, $proposals);
            $proposalRevisionCount = 0;
            $proposalWorkflowStates = [];
            foreach ($proposals as $index => $raw) {
                $proposalId = (string) ($raw['id'] ?? '');
                $workflow = $proposalWorkflow->record($proposalId);
                $revisions = array_values(array_filter((array) ($workflow['revisions'] ?? []), 'is_array'));
                $proposalRevisionCount += count($revisions);
                $workflowState = strtoupper((string) ($workflow['state'] ?? 'PENDING_REVIEW'));
                $proposalWorkflowStates[$workflowState] = ($proposalWorkflowStates[$workflowState] ?? 0) + 1;
                $latestRevision = $revisions === [] ? null : $revisions[array_key_last($revisions)];
                if (is_array($latestRevision['proposed_question'] ?? null)) $raw['proposed_question'] = $latestRevision['proposed_question'];
                $raw['_audit_workflow_state'] = $workflowState;
                $raw['_audit_revision_count'] = count($revisions);
                $raw['_audit_current_revision_number'] = is_array($latestRevision) ? (int) ($latestRevision['revision_number'] ?? count($revisions)) : 0;
                $q = self::normalizeQuestion($raw, 'PENDING_PROPOSAL');
                $key = 'PENDING_PROPOSAL:' . ((string) ($raw['id'] ?? $q['question_id']) ?: 'missing-' . $index);
                $items[] = ['source' => 'PENDING_PROPOSAL', 'source_index' => $index, 'question_id' => $q['question_id'], 'question_key' => $key, 'audit_record_id' => $this->auditRecordId($key), 'board_id' => $q['board_id'], 'subject_id' => $q['subject_id'], 'topic_id' => $q['topic_id'], 'approval_state' => 'PENDING_PROPOSAL', 'workflow_state' => $workflowState, 'proposal_revision_count' => count($revisions), 'current_revision_number' => (int) ($raw['_audit_current_revision_number'] ?? 0), 'content_fingerprint' => $this->fingerprint($raw, 'PENDING_PROPOSAL')];
                $proposalAuditRecords[$index] = $raw;
            }
            $fingerprint = hash('sha256', json_encode(array_column($items, 'content_fingerprint'), JSON_THROW_ON_ERROR));
            $result = ['items' => $items, 'canonical_count' => count($canonical), 'proposal_count' => count($proposals), 'proposal_revision_count' => $proposalRevisionCount, 'proposal_workflow_states' => $proposalWorkflowStates, 'inventory_fingerprint' => $fingerprint, 'error' => '', 'duplicate_ids' => array_filter($allIds, static fn(int $count): bool => $count > 1)];
            if ($withRecords) { $result['canonical_records'] = $canonical; $result['proposal_records'] = $proposalAuditRecords; }
            return $this->inventoryCache = $result;
        } catch (\Throwable $exception) {
            return $this->inventoryCache = ['items' => [], 'canonical_count' => 0, 'proposal_count' => 0, 'proposal_revision_count' => 0, 'proposal_workflow_states' => [], 'inventory_fingerprint' => '', 'error' => $this->text($exception->getMessage(), 180), 'duplicate_ids' => []] + ($withRecords ? ['canonical_records' => [], 'proposal_records' => []] : []);
        }
    }

    private function fingerprint(array $raw, string $source): string
    {
        if ($source === 'PENDING_PROPOSAL') {
            unset($raw['_audit_workflow_state'], $raw['_audit_revision_count'], $raw['_audit_current_revision_number']);
            return hash('sha256', json_encode($this->stableValue($raw), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        }
        foreach (['timesUsed', 'timesCorrect', 'timesIncorrect', 'updatedAt'] as $ignored) unset($raw[$ignored]);
        return hash('sha256', json_encode($this->stableValue($raw), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function stableValue(mixed $value): mixed
    {
        if (!is_array($value)) return $value;
        if (!array_is_list($value)) ksort($value, SORT_STRING);
        foreach ($value as $key => $child) $value[$key] = $this->stableValue($child);
        return $value;
    }

    private function auditRecordId(string $questionKey): string { return 'qar-' . hash('sha256', $questionKey); }

    private static function canonicalState(array $raw): string
    {
        $state = strtoupper((string) ($raw['approval_state'] ?? $raw['review_status'] ?? $raw['status'] ?? 'OTHER'));
        if (($raw['disabled'] ?? false) === true || (($raw['enabled'] ?? true) === false) || in_array($state, ['DISABLED', 'INACTIVE'], true)) return 'DISABLED';
        return match ($state) {
            'APPROVED' => 'APPROVED',
            'ACTIVE', 'PUBLISHED' => 'ACTIVE',
            'DRAFT' => 'DRAFT', 'QUARANTINED', 'QUARANTINE' => 'QUARANTINED',
            default => 'OTHER',
        };
    }

    private function answerResolves(string $answer, array $choices): bool
    {
        $needle = self::normalizeChoiceText($answer);
        foreach ($choices as $index => $choice) {
            $text = self::normalizeChoiceText((string) ($choice['text'] ?? ''));
            if ($needle !== '' && ($needle === $text || $needle === self::normalizeChoiceText((string) ($choice['id'] ?? '')) || in_array(strtoupper($answer), [chr(65 + $index), (string) ($index + 1)], true))) return true;
        }
        return false;
    }

    private function answerChoiceIndex(string $answer, array $choices): ?int
    {
        $needle = self::normalizeChoiceText($answer);
        foreach ($choices as $index => $choice) {
            if ($needle !== '' && ($needle === self::normalizeChoiceText((string) ($choice['text'] ?? ''))
                || $needle === self::normalizeChoiceText((string) ($choice['id'] ?? ''))
                || in_array(strtoupper($answer), [chr(65 + $index), (string) ($index + 1)], true))) return $index;
        }
        return null;
    }

    /** @return array{status:string,evidence:string} */
    private function studyCoverage(string $boardId, string $subjectId): array
    {
        $key = strtolower(trim($boardId)) . "\0" . strtolower(trim($subjectId));
        if (isset($this->studyCoverageCache[$key])) return $this->studyCoverageCache[$key];
        try {
            $boardKey = strtolower(trim($boardId));
            $resolvedSubjectId = \App\Services\Study\StudyLibraryService::canonicalLessonSubjectId($boardId, $subjectId);
            $availability = $this->studyAvailabilityByBoard[$boardKey] ??= \App\Services\Study\StudyLibraryService::lessonAvailabilityBySubject($boardId);
            $subject = $availability[$resolvedSubjectId] ?? $availability[$subjectId] ?? null;
            $lessons = (int) ($subject['lesson_count'] ?? 0);
            $resources = !empty($subject['resources_available']);
            $result = [
                'status' => ($lessons > 0 || $resources) ? 'SUPPORTING_CONTENT_PRESENT' : 'NO_PUBLISHED_SUPPORTING_CONTENT',
                'evidence' => 'Board ' . $boardId . ', subject ' . $subjectId
                    . ($resolvedSubjectId !== $subjectId ? ' (resolved historical alias ' . $resolvedSubjectId . ')' : '')
                    . ': ' . $lessons . ' published lesson(s); published resources ' . ($resources ? 'present' : 'not found') . '.',
            ];
        } catch (\Throwable $exception) {
            $result = ['status' => 'COVERAGE_NOT_CHECKED', 'evidence' => 'Study coverage could not be read from the configured study-content collections.'];
        }
        return $this->studyCoverageCache[$key] = $result;
    }

    /** @return array<string,int> */
    private function subjectCounts(array $items): array
    {
        $counts = [];
        foreach ($items as $item) {
            $key = (string) ($item['board_id'] ?? '') . ' / ' . (string) ($item['subject_id'] ?? 'UNKNOWN');
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        ksort($counts, SORT_NATURAL | SORT_FLAG_CASE);
        return $counts;
    }

    private function sourceIndex(): array
    {
        if ($this->sourceIndexCache !== null) return $this->sourceIndexCache;
        $out = [];
        foreach ($this->sourceRecords() as $id => $_source) $out[$id] = true;
        return $this->sourceIndexCache = $out;
    }

    private function sourceRecords(): array
    {
        if ($this->sourceRecordsCache !== null) return $this->sourceRecordsCache;
        $out = [];
        foreach ($this->storage->all('sources') as $source) if (is_array($source) && is_scalar($source['id'] ?? null)) $out[(string) $source['id']] ??= $source;
        return $this->sourceRecordsCache = $out;
    }

    private function unitSet(string $text): int
    {
        preg_match_all('/\b(?:mm|cm|m|km|mg|g|kg|ml|l|kPa|MPa|Pa|kN|N|kW|MW|W|kJ|MJ|J|°C|K|V|kV|A|mA|Hz|rpm|%|sq\.?\s*m|m²|m3|m³)\b/u', $text, $matches);
        return count(array_unique(array_map('mb_strtolower', $matches[0] ?? [])));
    }

    /** Extract only an explicitly labeled final numeric result, not incidental numbers. */
    private function explicitNumericResult(string $text): ?array
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $pattern = '/\b(?:final\s+answer|final\s+result)\s*(?:is|=|:)\s*([-+]?(?:\d+\/\d+|(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d+)?))\s*(%|percent(?:age)?|[a-zA-Zµμ°]+(?:\s*\/\s*[a-zA-Zµμ°]+)?)?/iu';
        if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER) < 1) return null;
        $match = $matches[array_key_last($matches)];
        $parsed = $this->numericScalar((string) $match[1] . (string) ($match[2] ?? ''), false);
        if ($parsed === null) return null;
        return $parsed + ['raw' => trim((string) $match[1] . (string) ($match[2] ?? ''))];
    }

    /** Parse a whole numeric answer or explicit result; do not search inside prose. */
    private function numericScalar(string $text, bool $answer): ?array
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(str_replace(["−", "–", "—"], "-", $text));
        if ($answer) {
            $text = preg_replace('/^(?:answer|option\s+[a-h])\s*[:.)-]?\s*/i', '', $text) ?? $text;
            $text = preg_replace('/\s*(?:\([^)]*\))?\s*$/u', '', trim($text)) ?? trim($text);
        }
        if (preg_match('/^([-+]?(?:\d+\/\d+|(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d+)?))\s*(%|percent(?:age)?|[a-zA-Zµμ°]+(?:\s*\/\s*[a-zA-Zµμ°]+)?)?$/iu', $text, $matches) !== 1) return null;
        $rawNumber = str_replace(',', '', (string) $matches[1]);
        if (str_contains($rawNumber, '/')) {
            [$numerator, $denominator] = array_map('floatval', explode('/', $rawNumber, 2));
            if ($denominator == 0.0) return null;
            $value = $numerator / $denominator;
        } else $value = (float) $rawNumber;
        $unit = mb_strtolower(preg_replace('/\s+/u', '', (string) ($matches[2] ?? '')) ?? '');
        if (in_array($unit, ['%', 'percent', 'percentage'], true)) {
            $value /= 100;
            $unit = '';
        }
        return ['value' => $value, 'unit' => $unit];
    }

    private function numericUnitsComparable(string $left, string $right): bool
    {
        $normalize = static fn(string $unit): string => mb_strtolower(preg_replace('/\s+/u', '', trim($unit)) ?? trim($unit));
        return $normalize($left) === $normalize($right);
    }

    private function historicalFlags(string $board, string $questionId): array
    {
        $flags = [];
        if (in_array($board, ['architecture', 'registered-electrical-engineering'], true)) $flags[] = ['code' => 'ARCH_REE_SCOPE_REVIEW', 'status' => 'OPEN_HISTORICAL_REVIEW', 'attribution' => 'Batch 778 acceptance record; qualified ARCH/REE scope review remains pending.'];
        if ($questionId === '1610') $flags[] = ['code' => 'QUESTION_1610_REVIEW', 'status' => 'OPEN_HISTORICAL_REVIEW', 'attribution' => 'Batch 778 acceptance record; the historical review request remains open. Existing limited calculation notes do not close the full academic review.'];
        return $flags;
    }

    private function runProgress(array $run): array
    {
        $total = max(1, (int) ($run['scope_total'] ?? 0));
        $processed = (int) ($run['processed'] ?? 0);
        $dupes = (int) ($run['duplicate_processed'] ?? 0);
        $completed = in_array($run['status'] ?? '', ['COMPLETED', 'COMPLETED_WITH_FAILURES', 'COMPLETED_WITH_SOURCE_CHANGES', 'FAILED_RECONCILIATION'], true);
        $overallProcessed = $processed + (int) ($run['failed'] ?? 0) + min($total, $dupes);
        $overallTotal = $total * 2;
        return [
            'run_id' => (string) ($run['run_id'] ?? ''), 'status' => (string) ($run['status'] ?? ''),
            'stage' => (string) ($run['stage'] ?? ''), 'processed' => $processed,
            'remaining' => max(0, (int) ($run['scope_total'] ?? 0) - $processed - (int) ($run['failed'] ?? 0)),
            'failed' => (int) ($run['failed'] ?? 0), 'failed_checks' => (int) ($run['failed'] ?? 0), 'duplicate_processed' => $dupes,
            'total' => (int) ($run['scope_total'] ?? 0), 'inventory_total' => (int) ($run['inventory_total'] ?? 0),
            'progress_percent' => $completed ? 100 : min(99, (int) floor(100 * $overallProcessed / max(1, $overallTotal))),
            'started_at' => (string) ($run['started_at'] ?? ''), 'completed_at' => $run['completed_at'] ?? null,
            'cancelled_at' => $run['cancelled_at'] ?? null, 'resumed_at' => $run['resumed_at'] ?? null,
            'resume_count' => (int) ($run['resume_count'] ?? 0), 'last_checkpoint_at' => (string) ($run['last_checkpoint_at'] ?? ''),
            'failure_reasons' => array_slice((array) ($run['failure_reasons'] ?? []), 0, 100),
            'audit_version' => (string) ($run['audit_version'] ?? ''),
        ];
    }

    private function matchesFinding(array $row, array $filters): bool
    {
        $map = ['board' => 'board_id', 'subject' => 'subject_id', 'topic' => 'topic_id', 'question_id' => 'question_id', 'severity' => 'severity', 'category' => 'category', 'status' => 'status', 'review_category' => 'review_category', 'approval_state' => 'approval_state', 'duplicate_group' => 'duplicate_group', 'assigned_reviewer' => 'assigned_reviewer'];
        foreach ($map as $filter => $field) {
            if ($filter === 'status' && ($filters[$filter] ?? '') === 'ALL') continue;
            if (($filters[$filter] ?? '') !== '' && strcasecmp((string) ($row[$field] ?? ''), $filters[$filter]) !== 0) return false;
        }
        $queue = strtoupper((string) ($filters['queue'] ?? 'ALL'));
        $code = (string) ($row['code'] ?? '');
        $category = (string) ($row['category'] ?? '');
        $classificationValue = (string) ($row['classification'] ?? '');
        $potentialErrorCodes = ['ANSWER_EXPLANATION_CONFLICT_CUE', 'NUMERIC_EXPLANATION_MISMATCH_CUE', 'CONFLICTING_DUPLICATE_ANSWER', 'AMBIGUOUS_WORDING_CUE'];
        if ($queue === 'PRIORITY' && in_array($code, ['SOURCE_CLAIM_REVIEW_REQUIRED', 'QUALIFIED_CONTENT_REVIEW'], true)) return false;
        if ($queue === 'DEFECTS' && $classificationValue !== 'AUTOMATED_CONFIRMED_DEFECT' && !in_array($code, $potentialErrorCodes, true)) return false;
        if ($queue === 'SOURCE_TASKS' && ($category !== 'SOURCE_EVIDENCE' || $code === 'SOURCE_CLAIM_REVIEW_REQUIRED')) return false;
        if ($queue === 'UNVERIFIED' && !in_array($code, ['SOURCE_CLAIM_REVIEW_REQUIRED', 'QUALIFIED_CONTENT_REVIEW'], true)) return false;
        if ($queue === 'DUPLICATES' && $category !== 'DUPLICATE_SIMILARITY') return false;
        if ($queue === 'EDITORIAL' && !in_array($code, ['EDITORIAL_TEXT_CONCERN', 'EXPLANATION_REPEATS_ANSWER', 'NEGATIVE_WORDING_REVIEW', 'INCOMPLETE_STEM_REVIEW'], true)) return false;
        if ($queue === 'COVERAGE' && $category !== 'COVERAGE_OBSERVATION') return false;
        if ($queue === 'HISTORICAL' && !in_array($code, ['ARCH_REE_SCOPE_REVIEW', 'QUESTION_1610_REVIEW'], true)) return false;
        if ($filters['review_status'] !== '' && strcasecmp((string) ($row['review_status'] ?? ''), $filters['review_status']) !== 0) return false;
        $classification = $filters['classification'] !== '' ? $filters['classification'] : $filters['source_status'];
        if ($classification !== '' && strcasecmp((string) ($row['classification'] ?? ''), $classification) !== 0) return false;
        $date = substr((string) ($row['detected_at'] ?? ''), 0, 10);
        if ($filters['date_from'] !== '' && $date < $filters['date_from']) return false;
        if ($filters['date_to'] !== '' && $date > $filters['date_to']) return false;
        $needle = mb_strtolower($filters['search']);
        if ($needle !== '') {
            $haystack = mb_strtolower(implode(' ', array_map('strval', [$row['question_id'] ?? '', $row['title'] ?? '', $row['evidence'] ?? '', $row['reason'] ?? '', $row['code'] ?? '', $row['subject_id'] ?? '', $row['topic_id'] ?? ''])));
            if (mb_stripos($haystack, $needle) === false) return false;
        }
        return true;
    }

    private function indexById(array $records): array
    {
        $out = [];
        foreach ($records as $record) if (is_array($record) && is_scalar($record['id'] ?? null)) $out[(string) $record['id']] = $record;
        return $out;
    }

    private function currentRun(): ?array { return $this->storage->find(self::RUNS, 'current'); }

    private function upsert(string $collection, array $row): void
    {
        $id = trim((string) ($row['id'] ?? ''));
        if ($id === '') throw new RuntimeException('AUDIT_RECORD_ID_REQUIRED');
        if ($this->storage->find($collection, $id) === null) $this->storage->create($collection, $row);
        else $this->storage->update($collection, $id, $row);
        if ($collection === self::FINDINGS) $this->findingCache = null;
    }

    /** Keep multiple read-only dashboard projections from decoding JSON findings repeatedly. */
    private function allFindings(): array
    {
        return $this->findingCache ??= $this->storage->all(self::FINDINGS);
    }

    private function withLock(callable $callback): mixed
    {
        if ($this->storagePath === '') throw new RuntimeException('AUDIT_STORAGE_UNAVAILABLE');
        if (!is_dir($this->storagePath) && !@mkdir($this->storagePath, 0700, true) && !is_dir($this->storagePath)) throw new RuntimeException('AUDIT_STORAGE_UNAVAILABLE');
        $real = realpath($this->storagePath);
        $public = realpath(dirname(__DIR__, 4) . '/public');
        if (!is_string($real) || (is_string($public) && ($real === $public || str_starts_with($real, $public . DIRECTORY_SEPARATOR)))) throw new RuntimeException('AUDIT_STORAGE_MUST_BE_PRIVATE');
        $path = $real . DIRECTORY_SEPARATOR . '.question-audit.lock';
        if (is_link($path)) throw new RuntimeException('AUDIT_LOCK_PATH_UNSAFE');
        $handle = @fopen($path, 'c');
        if (!is_resource($handle) || !flock($handle, LOCK_EX | LOCK_NB)) {
            if (is_resource($handle)) fclose($handle);
            throw new RuntimeException('AUDIT_RUN_LOCKED');
        }
        try { return $callback(); }
        finally { flock($handle, LOCK_UN); fclose($handle); }
    }

    private function pendingCorrectionCount(): int
    {
        $count = 0;
        foreach ($this->storage->all('academic-correction-proposals') as $proposal) {
            if (!is_array($proposal)) continue;
            $workflow = $this->storage->find('academic-proposal-workflow', (string) ($proposal['id'] ?? ''));
            $state = strtoupper((string) ($workflow['state'] ?? 'PENDING_REVIEW'));
            if (!in_array($state, ['REJECTED', 'DEFERRED'], true) && empty($workflow['imported'])) $count++;
        }
        return $count;
    }

    private function pendingAcademicProposalCount(): int
    {
        return count(array_filter(
            AcademicReviewProposalService::all(),
            static fn(array $proposal): bool => strtoupper((string) ($proposal['primary_disposition'] ?? '')) === 'PENDING_ACADEMIC_REVIEW'
        ));
    }

    /** @return array<string,string> */
    private function proposalStatusesByQuestion(): array
    {
        $out = [];
        foreach (AcademicReviewProposalService::all() as $proposal) {
            $questionId = (string) ($proposal['question_id'] ?? '');
            if ($questionId === '') continue;
            $workflow = $this->storage->find('academic-proposal-workflow', (string) ($proposal['id'] ?? ''));
            $out[$questionId] = (string) ($workflow['state'] ?? 'PENDING_REVIEW');
        }
        return $out;
    }

    private function lastSuccessfulAudit(?array $run): string
    {
        if (is_array($run) && in_array($run['status'] ?? '', ['COMPLETED', 'COMPLETED_WITH_FAILURES'], true)) return (string) ($run['completed_at'] ?? '');
        foreach (array_reverse($this->storage->all(self::RUNS)) as $candidate) if (is_array($candidate) && in_array($candidate['status'] ?? '', ['COMPLETED', 'COMPLETED_WITH_FAILURES'], true)) return (string) ($candidate['completed_at'] ?? '');
        return '';
    }

    private function auditStorageBytes(): int
    {
        $config = (array) App::config('database', []);
        if (($config['driver'] ?? '') === 'sqlite') {
            $sqlitePath = (string) ($config['sqlite_path'] ?? '');
            if ($sqlitePath !== '' && is_file($sqlitePath)) {
                try {
                    $pdo = new \PDO('sqlite:' . $sqlitePath, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
                    $collections = [self::RUNS, self::ITEMS, self::RECORDS, self::FINDINGS, self::REVIEWS];
                    $marks = implode(',', array_fill(0, count($collections), '?'));
                    $statement = $pdo->prepare('SELECT COALESCE(SUM(length(payload)), 0) FROM storage_records WHERE collection IN (' . $marks . ')');
                    $statement->execute($collections);
                    return max(0, (int) $statement->fetchColumn());
                } catch (\Throwable) {
                    return 0;
                }
            }
        }
        $bytes = 0;
        foreach ([self::RUNS, self::ITEMS, self::RECORDS, self::FINDINGS, self::REVIEWS] as $collection) {
            $path = rtrim($this->storagePath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $collection . '.json';
            if (is_file($path)) $bytes += (int) @filesize($path);
        }
        return $bytes;
    }

    private function findById(array $records, string $questionId, string $source): ?array
    {
        foreach ($records as $record) {
            if (!is_array($record)) continue;
            $id = $source === 'PENDING_PROPOSAL' ? (string) ($record['question_id'] ?? '') : (string) ($record['id'] ?? '');
            if ($id === $questionId) return $record;
        }
        return null;
    }

    private static function normalizeText(string $value): string
    {
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = str_replace(["’", "‘", "“", "”", "—", "–"], ["'", "'", '"', '"', '-', '-'], $value);
        $value = mb_strtolower($value);
        $value = preg_replace('/[^\pL\pN]+/u', ' ', $value) ?? $value;
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    /** Preserve operators so distinct mathematical choices cannot collapse into duplicates. */
    private static function normalizeChoiceText(string $value): string
    {
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = str_replace(
            ['’', '‘', '“', '”', '−', '–', '—', '‒', '﹣'],
            ["'", "'", '"', '"', '-', '-', '-', '-', '-'],
            $value
        );
        $value = mb_strtolower($value);
        $value = preg_replace('/\s*([+\-×÷=<>^*\/.%±≤≥≠()])\s*/u', '$1', $value) ?? $value;
        $value = preg_replace('/(?<=\pL)\s+(?=\pN)|(?<=\pN)\s+(?=\pL)/u', '', $value) ?? $value;
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    private function tokenSet(string $stem): array
    {
        $stop = ['which', 'what', 'when', 'where', 'while', 'whose', 'their', 'there', 'would', 'could', 'should', 'about', 'after', 'before', 'from', 'that', 'this', 'these', 'those', 'with', 'have', 'does', 'using', 'following', 'based'];
        $tokens = preg_split('/\s+/u', self::normalizeText($stem), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = [];
        foreach ($tokens as $token) if (mb_strlen($token) >= 4 && !in_array($token, $stop, true)) $out[$token] = true;
        return array_keys($out);
    }

    private function sortStrings(array $values): array
    {
        sort($values, SORT_STRING);
        return $values;
    }

    private function clip(string $value, int $length): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? $value);
        return mb_substr($value, 0, $length, 'UTF-8');
    }

    private function text(mixed $value, int $limit): string
    {
        if (!is_scalar($value)) return '';
        $text = trim((string) $value);
        return mb_substr($text, 0, $limit, 'UTF-8');
    }
}
