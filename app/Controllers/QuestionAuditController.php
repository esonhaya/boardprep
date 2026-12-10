<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\App;
use App\Services\Question\QuestionAuditService;
use App\Services\Shared\CsrfTokenService;
use RuntimeException;
use Throwable;

/** Local/restricted developer surface; routes are registered only outside production. */
final class QuestionAuditController extends BaseDeveloperController
{
    public static function index(): void
    {
        self::requireLocalDeveloper();
        $service = new QuestionAuditService();
        try {
            $query = Request::query();
            $summary = $service->summary();
            if (($query['profile'] ?? '') === '1') {
                $summaryProfile = json_encode($service->summaryPerformanceMetrics(), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                header('X-BoardPrep-Audit-Summary-Profile: ' . base64_encode($summaryProfile));
            }
            $catalog = $service->catalog();
            $page = $service->findingsPage($query);
            $questionList = (string) ($query['question_list'] ?? '') === '1' ? $service->questionsPage($query) : null;
            self::renderDeveloper('developer/question-audit/index', [
                'pageTitle' => 'Question Audit Center', 'summary' => $summary,
                'catalog' => $catalog, 'page' => $page, 'questionList' => $questionList,
                'csrfToken' => CsrfTokenService::token(),
            ]);
        } catch (Throwable $exception) {
            self::renderDeveloper('developer/question-audit/index', [
                'pageTitle' => 'Question Audit Center', 'summary' => [], 'catalog' => ['boards' => [], 'subjects' => [], 'topics' => []],
                'page' => ['items' => [], 'total' => 0, 'page' => 1, 'pages' => 1, 'filters' => []],
                'questionList' => null, 'csrfToken' => CsrfTokenService::token(), 'loadError' => self::safeError($exception),
            ]);
        }
    }

    public static function question(): void
    {
        self::requireLocalDeveloper();
        $service = new QuestionAuditService();
        $id = Request::queryString('id');
        $source = Request::queryString('source', 'CANONICAL');
        $detail = $service->questionDetail($id, $source, Request::queryString('key'));
        if ($detail === null) Response::text('Question was not found in the authoritative inventory.', 404);
        self::renderDeveloper('developer/question-audit/question', [
            'pageTitle' => 'Question Audit · ' . $id, 'detail' => $detail,
            'csrfToken' => CsrfTokenService::token(),
            'returnUrl' => self::safeReturn(Request::queryString('return')),
            'notice' => Request::queryString('notice') === '' ? '' : self::safeError(Request::queryString('notice')),
        ]);
    }

    public static function start(): never
    {
        self::requireLocalDeveloper();
        self::requireCsrf();
        try {
            $mode = self::input('mode', 'all');
            $selected = self::inputArray('selected_ids');
            $service = new QuestionAuditService();
            $run = $service->startRun([
                'board' => self::input('board'), 'subject' => self::input('subject'),
                'question_id' => self::input('question_id'),
                'source' => self::input('source'),
            ], $mode, $selected);
            Response::json(['ok' => true, 'run' => $run, 'metrics' => $service->startPerformanceMetrics()]);
        } catch (Throwable $exception) {
            Response::json(['ok' => false, 'error' => self::safeError($exception)], 409);
        }
    }

    public static function process(): never
    {
        self::requireLocalDeveloper();
        self::requireCsrf();
        try {
            $limit = filter_var(Request::input('limit', QuestionAuditService::BATCH_SIZE), FILTER_VALIDATE_INT);
            $startedAt = hrtime(true);
            $service = new QuestionAuditService();
            $run = $service->processBatch(is_int($limit) ? $limit : QuestionAuditService::BATCH_SIZE);
            Response::json(['ok' => true, 'run' => $run, 'metrics' => [
                'request_duration_ms' => round((hrtime(true) - $startedAt) / 1_000_000, 3),
                'peak_memory_bytes' => memory_get_peak_usage(true),
            ] + $service->processPerformanceMetrics()]);
        } catch (Throwable $exception) {
            Response::json(['ok' => false, 'error' => self::safeError($exception)], 409);
        }
    }

    public static function cancel(): never
    {
        self::requireLocalDeveloper();
        self::requireCsrf();
        try {
            Response::json(['ok' => true, 'run' => (new QuestionAuditService())->cancelRun()]);
        } catch (Throwable $exception) {
            Response::json(['ok' => false, 'error' => self::safeError($exception)], 409);
        }
    }

    public static function review(): never
    {
        self::requireLocalDeveloper();
        self::requireCsrf();
        $key = self::input('question_key');
        $action = strtoupper(self::input('action'));
        if ($action === 'RERUN') {
            try {
                $source = self::input('source', 'CANONICAL');
                $key = self::input('question_key');
                $run = (new QuestionAuditService())->startRun(['question_id' => self::input('question_id'), 'source' => $source], 'question', [$key !== '' ? $key : self::input('question_id')]);
                Response::redirect(self::withQuery(self::safeReturn(self::input('return')), ['audit_started' => (string) ($run['run_id'] ?? '')]), 303);
            } catch (Throwable $exception) {
                Response::redirect('/question-audit/question?id=' . rawurlencode(self::input('question_id')) . '&source=' . rawurlencode(self::input('source')) . '&notice=' . rawurlencode(self::safeError($exception)), 303);
            }
        }
        try {
            $actor = 'local-developer';
            if (class_exists(\App\Services\Accounts\AccountSessionService::class)) {
                $account = \App\Services\Accounts\AccountSessionService::current();
                if (is_array($account)) $actor = (string) ($account['account_id'] ?? $actor);
            }
            $service = new QuestionAuditService();
            if ($action === 'RECORD_INVESTIGATION') {
                $input = Request::input();
                if (!is_array($input)) $input = [];
                $input['sources'] = is_array($input['sources'] ?? null) ? $input['sources'] : [];
                $related = (array) ($input['related_question_ids'] ?? []);
                $relatedIds = [];
                foreach ($related as $value) foreach (explode(',', (string) $value) as $relatedId) {
                    $relatedId = trim($relatedId);
                    if ($relatedId !== '') $relatedIds[] = $relatedId;
                }
                $input['related_question_ids'] = array_values(array_unique($relatedIds));
                $service->recordAcademicInvestigation($key, $actor, $input);
                Response::redirect('/question-audit/question?id=' . rawurlencode(self::input('question_id')) . '&source=' . rawurlencode(self::input('source')) . '&return=' . rawurlencode(self::safeReturn(self::input('return'))) . '&notice=Investigation%20evidence%20saved%20as%20unverified', 303);
            }
            $service->reviewAction($key, $action, $actor, [
                'reason' => self::input('reason'), 'assigned_reviewer' => self::input('assigned_reviewer'),
                'finding_id' => self::input('finding_id'), 'review_category' => self::input('review_category'),
            ]);
            Response::redirect('/question-audit/question?id=' . rawurlencode(self::input('question_id')) . '&source=' . rawurlencode(self::input('source')) . '&return=' . rawurlencode(self::safeReturn(self::input('return'))) . '&notice=Action%20recorded', 303);
        } catch (Throwable $exception) {
            Response::redirect('/question-audit/question?id=' . rawurlencode(self::input('question_id')) . '&source=' . rawurlencode(self::input('source')) . '&return=' . rawurlencode(self::safeReturn(self::input('return'))) . '&notice=' . rawurlencode(self::safeError($exception)), 303);
        }
    }

    public static function correction(): never
    {
        self::requireLocalDeveloper();
        self::requireCsrf();
        $questionId = self::input('question_id');
        $return = self::safeReturn(self::input('return'));
        $actor = 'local-developer';
        if (class_exists(\App\Services\Accounts\AccountSessionService::class)) {
            $account = \App\Services\Accounts\AccountSessionService::current();
            if (is_array($account)) $actor = (string) ($account['account_id'] ?? $actor);
        }
        try {
            $input = Request::input();
            if (!is_array($input)) $input = [];
            $proposal = (new QuestionAuditService())->createCorrectionProposal($questionId, $actor, $input);
            $url = '/question-audit/question?id=' . rawurlencode($questionId) . '&source=CANONICAL&return=' . rawurlencode($return) . '&notice=Correction%20proposal%20created';
            Response::redirect($url . '&proposal=' . rawurlencode((string) $proposal['id']), 303);
        } catch (Throwable $exception) {
            Response::redirect('/question-audit/question?id=' . rawurlencode($questionId) . '&source=CANONICAL&return=' . rawurlencode($return) . '&notice=' . rawurlencode(self::safeError($exception)), 303);
        }
    }

    public static function bulk(): never
    {
        self::requireLocalDeveloper();
        self::requireCsrf();
        $ids = array_slice(self::inputArray('selected_ids'), 0, 200);
        $action = strtoupper(self::input('action'));
        $return = self::safeReturn(self::input('return'));
        try {
            if ($ids === []) throw new RuntimeException('SELECT_AT_LEAST_ONE_QUESTION');
            if ($action === 'RERUN_SELECTED') {
                $run = (new QuestionAuditService())->startRun([], 'question', $ids);
                Response::redirect(self::withQuery($return, ['audit_started' => (string) $run['run_id']]), 303);
            }
            if (!in_array($action, ['MARK_REVIEW', 'REQUEST_SOURCE', 'SET_REVIEW_CATEGORY'], true)) throw new RuntimeException('BULK_ACTION_NOT_ALLOWED');
            $service = new QuestionAuditService();
            $actor = 'local-developer';
            if (class_exists(\App\Services\Accounts\AccountSessionService::class)) {
                $account = \App\Services\Accounts\AccountSessionService::current();
                if (is_array($account)) $actor = (string) ($account['account_id'] ?? $actor);
            }
            foreach ($ids as $id) {
                $questionKey = str_contains($id, ':') ? $id : 'CANONICAL:' . $id;
                $service->reviewAction($questionKey, $action, $actor, ['review_category' => self::input('review_category')]);
            }
            Response::redirect(self::withQuery($return, ['bulk_updated' => (string) count($ids)]), 303);
        } catch (Throwable $exception) {
            Response::redirect(self::withQuery($return, ['notice' => self::safeError($exception)]), 303);
        }
    }

    public static function export(): never
    {
        self::requireLocalDeveloper();
        $service = new QuestionAuditService();
        $ids = array_filter(explode(',', Request::queryString('ids')));
        $rows = $service->iterateFindingsForExport(Request::query(), $ids);
        $format = strtolower(Request::queryString('format', 'csv'));
        if ($format === 'json') {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="boardprep-question-audit.json"');
            echo '{"audit_version":' . json_encode(QuestionAuditService::RULE_VERSION)
                . ',"generated_at":' . json_encode(gmdate(DATE_ATOM)) . ',"findings":[';
            $first = true;
            foreach ($rows as $row) {
                if (!$first) echo ',';
                echo json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                $first = false;
            }
            echo ']}';
            exit;
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="boardprep-question-audit.csv"');
        $out = fopen('php://output', 'wb');
        fputcsv($out, [
            'finding_id', 'question_key', 'source', 'question_id', 'approval_state', 'board_id', 'subject_id', 'topic_id',
            'finding_category', 'finding_code', 'severity', 'verification_classification', 'finding_status', 'review_status',
            'review_category', 'assigned_reviewer', 'source_status', 'proposed_correction_status', 'duplicate_group',
            'evidence', 'reason', 'severity_basis', 'audit_version', 'detected_at', 'last_seen_at', 'question_fingerprint',
        ], ',', '"', '');
        foreach ($rows as $row) {
            $values = [
                $row['id'] ?? '', $row['question_key'] ?? '', $row['source'] ?? '', $row['question_id'] ?? '', $row['approval_state'] ?? '',
                $row['board_id'] ?? '', $row['subject_id'] ?? '', $row['topic_id'] ?? '', $row['category'] ?? '', $row['code'] ?? '',
                $row['severity'] ?? '', $row['classification'] ?? '', $row['status'] ?? '', $row['review_status'] ?? 'NOT_REVIEWED',
                $row['review_category'] ?? '', $row['assigned_reviewer'] ?? '', $row['source_status'] ?? '', $row['proposal_status'] ?? 'NONE',
                $row['duplicate_group'] ?? '', $row['evidence'] ?? '', $row['reason'] ?? '', $row['severity_reason'] ?? '',
                $row['audit_version'] ?? '', $row['detected_at'] ?? '', $row['last_seen_at'] ?? '', $row['content_fingerprint'] ?? '',
            ];
            fputcsv($out, array_map([self::class, 'csvCell'], $values), ',', '"', '');
        }
        fclose($out);
        exit;
    }

    public static function csvCell(mixed $value): string
    {
        $text = is_scalar($value) ? (string) $value : '';
        if (preg_match('/^[\s]*[=+@\-]/', $text) === 1) $text = "'" . $text;
        return $text;
    }

    private static function requireCsrf(): void
    {
        if (!CsrfTokenService::valid(Request::input('csrf_token'))) Response::text('Invalid CSRF token.', 403);
    }

    /** The Audit Center is a local developer tool, never a network-facing route. */
    private static function requireLocalDeveloper(): void
    {
        $environment = App::config('environment');
        $remote = strtolower(trim((string) ($_SERVER['REMOTE_ADDR'] ?? '')));
        $isLoopback = in_array($remote, ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true);
        if ($environment === 'production' || !$isLoopback) {
            Response::text('Not found.', 404);
        }
    }

    private static function input(string $key, string $default = ''): string
    {
        $value = Request::input($key, $default);
        return is_scalar($value) ? mb_substr(trim((string) $value), 0, 2000, 'UTF-8') : $default;
    }

    /** @return list<string> */
    private static function inputArray(string $key): array
    {
        $value = Request::input($key, []);
        if (!is_array($value)) return [];
        return array_values(array_unique(array_filter(array_map(static fn(mixed $item): string => is_scalar($item) ? mb_substr(trim((string) $item), 0, 180, 'UTF-8') : '', $value))));
    }

    private static function safeReturn(string $value): string
    {
        $path = parse_url($value, PHP_URL_PATH);
        if ($value === '' || $value[0] !== '/' || str_starts_with($value, '//') || $path !== '/question-audit') return '/question-audit';
        return $value;
    }

    /** @param array<string,string> $values */
    private static function withQuery(string $url, array $values): string
    {
        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($values);
    }

    private static function safeError(Throwable|string $exception): string
    {
        $text = is_string($exception)
            ? $exception
            : ($exception instanceof RuntimeException ? $exception->getMessage() : 'AUDIT_OPERATION_FAILED');
        return preg_replace('/[^A-Za-z0-9_:\-,. ]/', '', $text) ?: 'AUDIT_OPERATION_FAILED';
    }
}
