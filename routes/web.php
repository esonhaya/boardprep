<?php

declare(strict_types=1);

use App\Controllers\BoardController;
use App\Controllers\AcceptanceCenterController;
use App\Controllers\AccountController;
use App\Controllers\SocialAuthController;
use App\Controllers\FacebookDataDeletionController;
use App\Controllers\AcademicReviewController;
use App\Controllers\BlueprintController;
use App\Controllers\BlueprintHealthController;
use App\Controllers\CoverageController;
use App\Controllers\DashboardController;
use App\Controllers\DataHandlingController;
use App\Controllers\FlashcardController;
use App\Controllers\DeveloperToolsController;
use App\Controllers\DoctorDashboardController;
use App\Controllers\DoctorRunController;
use App\Controllers\DeveloperReadinessController;
use App\Controllers\HomeController;
use App\Controllers\HistoryController;
use App\Controllers\LearningProfileController;
use App\Controllers\LearnerQuestionReportController;
use App\Controllers\MyNotesController;
use App\Controllers\MistakeNotebookController;
use App\Controllers\MetadataRepairController;
use App\Controllers\ProgressController;
use App\Controllers\QuestionEditorController;
use App\Controllers\QuestionExportController;
use App\Controllers\QuestionImportController;
use App\Controllers\QuestionInspectorController;
use App\Controllers\QuestionQualityController;
use App\Controllers\QuestionAuditController;
use App\Controllers\QuizFlowController;
use App\Controllers\QuestionIssueReportsController;
use App\Controllers\SubjectController;
use App\Controllers\StudyDashboardController;
use App\Controllers\StudyCalendarController;
use App\Controllers\StudyLibraryController;
use App\Controllers\TaxonomyController;
use App\Core\App;
use App\Services\Accounts\AccountFeatureGate;

$router->get(
    "/",
    [HomeController::class, "index"]
);
$router->get("/exams", [HomeController::class, "exams"]);
$router->get("/privacy", [DataHandlingController::class, "index"]);
$router->get("/terms", [DataHandlingController::class, "terms"]);
$router->get("/privacy/export", [DataHandlingController::class, "export"]);
$router->post("/privacy/data/clear", [DataHandlingController::class, "clear"]);
$router->post('/account/social/facebook/deauthorize', [FacebookDataDeletionController::class, 'deauthorize']);
$router->post('/account/social/facebook/data-deletion', [FacebookDataDeletionController::class, 'requestDeletion']);

$router->get(
    "/grammar",
    function () {
        \App\Core\View::render(
            "grammar/index",
            [
                "pageTitle" => "Grammar"
            ]
        );
    }
);

$router->get(
    "/dashboard",
    [DashboardController::class, "index"]
);

$router->get(
    "/history",
    [HistoryController::class, "index"]
);

$router->get(
    "/history/result",
    [HistoryController::class, "result"]
);

$router->get('/mistake-notebook', [MistakeNotebookController::class, 'index']);
$router->get('/mistake-notebook/review', [MistakeNotebookController::class, 'review']);
$router->post('/mistake-notebook/practice', [MistakeNotebookController::class, 'practice']);

$router->get(
    "/quiz",
    [QuizFlowController::class, "handle"]
);

$router->post(
    "/quiz",
    [QuizFlowController::class, "handle"]
);

$router->get(
    "/study",
    [StudyDashboardController::class, "index"]
);
$router->get('/study-calendar', [StudyCalendarController::class, 'index']);
$router->post('/study-calendar', [StudyCalendarController::class, 'save']);
$router->post('/study-calendar/task', [StudyCalendarController::class, 'updateTask']);
$router->get("/study-library", [StudyLibraryController::class, "index"]);
$router->get("/study-library/practice", [StudyLibraryController::class, "practice"]);
$router->get('/my-notes', [MyNotesController::class, 'index']);
$router->post('/my-notes/save', [MyNotesController::class, 'save']);
$router->post('/my-notes/delete', [MyNotesController::class, 'delete']);
$router->post('/my-notes/practice', [MyNotesController::class, 'practice']);

$router->get(
    "/profile",
    [LearningProfileController::class, "index"]
);
$router->post('/profile/preferences', [LearningProfileController::class, 'savePreferences']);

$router->get(
    "/progress",
    [ProgressController::class, "index"]
);

$router->get('/flashcards', [FlashcardController::class, 'index']);
$router->get('/flashcards/missed', [FlashcardController::class, 'missed']);
$router->get('/flashcards/review', [FlashcardController::class, 'review']);
$router->post('/flashcards/review', [FlashcardController::class, 'submitReview']);
$router->get('/question-report', [LearnerQuestionReportController::class, 'create']);
$router->post('/question-report', [LearnerQuestionReportController::class, 'submit']);
$router->get('/question-reports', [LearnerQuestionReportController::class, 'index']);

if (App::config('environment') !== 'production') {

if (AccountFeatureGate::enabled()) {
    $router->get('/account', [AccountController::class, 'index']);
    $router->get('/account/register', [AccountController::class, 'registrationForm']);
    $router->post('/account/register', [AccountController::class, 'register']);
    $router->get('/account/login', [AccountController::class, 'loginForm']);
    $router->post('/account/login', [AccountController::class, 'login']);
    $router->post('/account/logout', [AccountController::class, 'logout']);
    $router->get('/account/profile', [AccountController::class, 'profile']);
    $router->get('/account/security', [AccountController::class, 'security']);
    $router->post('/account/password', [AccountController::class, 'changePassword']);
    $router->post('/account/recovery-codes', [AccountController::class, 'rotateRecoveryCodes']);
    $router->get('/account/recover', [AccountController::class, 'recoveryForm']);
    $router->post('/account/recover', [AccountController::class, 'recover']);
    $router->post('/account/export', [AccountController::class, 'export']);
    $router->post('/account/deletion-request', [AccountController::class, 'requestDeletion']);
    $router->get('/account/social/google/start', [SocialAuthController::class, 'startGoogle']);
    $router->get('/account/social/facebook/start', [SocialAuthController::class, 'startFacebook']);
    $router->get('/account/social/google/callback', [SocialAuthController::class, 'callbackGoogle']);
    $router->get('/account/social/facebook/callback', [SocialAuthController::class, 'callbackFacebook']);
    $router->post('/account/social/google/link', [SocialAuthController::class, 'linkGoogle']);
    $router->post('/account/social/facebook/link', [SocialAuthController::class, 'linkFacebook']);
    $router->post('/account/social/google/enroll-password', [SocialAuthController::class, 'enrollPasswordGoogle']);
    $router->post('/account/social/facebook/enroll-password', [SocialAuthController::class, 'enrollPasswordFacebook']);
    $router->post('/account/social/google/confirm-delete', [SocialAuthController::class, 'confirmDeleteGoogle']);
    $router->post('/account/social/facebook/confirm-delete', [SocialAuthController::class, 'confirmDeleteFacebook']);
    $router->post('/account/social/google/confirm-export', [SocialAuthController::class, 'confirmExportGoogle']);
    $router->post('/account/social/facebook/confirm-export', [SocialAuthController::class, 'confirmExportFacebook']);
    $router->post('/account/social/google/confirm-unlink', [SocialAuthController::class, 'confirmUnlinkGoogle']);
    $router->post('/account/social/facebook/confirm-unlink', [SocialAuthController::class, 'confirmUnlinkFacebook']);
    $router->post('/account/social/google/confirm-recovery', [SocialAuthController::class, 'confirmRecoveryCodesGoogle']);
    $router->post('/account/social/facebook/confirm-recovery', [SocialAuthController::class, 'confirmRecoveryCodesFacebook']);
    $router->post('/account/social/unlink', [SocialAuthController::class, 'unlink']);
    $router->post('/account/password/enroll', [SocialAuthController::class, 'enrollPassword']);
}

$router->get('/developer/acceptance', [AcceptanceCenterController::class, 'index']);
$router->get('/developer/acceptance/data', [AcceptanceCenterController::class, 'data']);
$router->get('/developer/acceptance/build', [AcceptanceCenterController::class, 'build']);
$router->get('/developer/acceptance/export', [AcceptanceCenterController::class, 'export']);
$router->post('/developer/acceptance/update', [AcceptanceCenterController::class, 'update']);

$router->get(
    "/developer",
    [DeveloperToolsController::class, "index"]
);
$router->get(
    "/developer/content-intelligence",
    [DeveloperToolsController::class, "contentIntelligence"]
);
$router->get("/developer/study-library", [StudyLibraryController::class, "developer"]);
$router->get('/developer/question-origin', [\App\Controllers\QuestionOriginDiagnosticController::class, 'index']);

$router->get(
    "/developer/doctor",
    [DoctorDashboardController::class, "index"]
);
$router->get('/developer/readiness', [DeveloperReadinessController::class, 'index']);

$router->post(
    "/developer/doctor/run",
    [DoctorRunController::class, "run"]
);

$router->get(
    "/boards",
    [BoardController::class, "index"]
);

$router->get(
    "/board/create",
    [BoardController::class, "create"]
);

$router->get(
    "/board/view",
    [BoardController::class, "show"]
);

$router->post(
    "/board/save",
    [BoardController::class, "save"]
);

$router->post(
    "/board/archive",
    [BoardController::class, "archive"]
);

$router->post(
    "/board/activate",
    [BoardController::class, "activate"]
);

$router->get(
    "/subjects",
    [SubjectController::class, "index"]
);

$router->get(
    "/subject/create",
    [SubjectController::class, "create"]
);

$router->post(
    "/subject/save",
    [SubjectController::class, "save"]
);

$router->get(
    "/subject/edit",
    [SubjectController::class, "edit"]
);

$router->post(
    "/subject/update",
    [SubjectController::class, "update"]
);

$router->get(
    "/subject/view",
    [SubjectController::class, "show"]
);

$router->post(
    "/subject/archive",
    [SubjectController::class, "archive"]
);

$router->post(
    "/subject/activate",
    [SubjectController::class, "activate"]
);

$router->get(
    "/question-editor",
    [QuestionEditorController::class, "index"]
);

$router->get(
    "/question-editor/create",
    [QuestionEditorController::class, "create"]
);

$router->get(
    "/question-editor/edit",
    [QuestionEditorController::class, "edit"]
);

$router->post(
    "/question-editor/save",
    [QuestionEditorController::class, "save"]
);

$router->post(
    "/question-editor/update",
    [QuestionEditorController::class, "update"]
);

$router->post(
    "/question-editor/archive",
    [QuestionEditorController::class, "archive"]
);

$router->post(
    "/question-editor/restore",
    [QuestionEditorController::class, "restore"]
);

$router->post(
    "/question-editor/share",
    [QuestionEditorController::class, "share"]
);

$router->post(
    "/question-editor/placement",
    [QuestionEditorController::class, "placement"]
);

$router->post(
    "/question-editor/unshare",
    [QuestionEditorController::class, "unshare"]
);

$router->post(
    "/question-editor/duplicate",
    [QuestionEditorController::class, "duplicate"]
);

$router->get(
    "/question-export",
    [QuestionExportController::class, "export"]
);

$router->get(
    "/question-import",
    [QuestionImportController::class, "index"]
);

$router->post(
    "/question-import/import",
    [QuestionImportController::class, "import"]
);

$router->get(
    "/question-quality",
    [QuestionQualityController::class, "index"]
);

$router->get('/question-audit', [QuestionAuditController::class, 'index']);
$router->get('/question-audit/question', [QuestionAuditController::class, 'question']);
$router->get('/question-audit/export', [QuestionAuditController::class, 'export']);
$router->post('/question-audit/run', [QuestionAuditController::class, 'start']);
$router->post('/question-audit/process', [QuestionAuditController::class, 'process']);
$router->post('/question-audit/cancel', [QuestionAuditController::class, 'cancel']);
$router->post('/question-audit/review', [QuestionAuditController::class, 'review']);
$router->post('/question-audit/correction', [QuestionAuditController::class, 'correction']);
$router->post('/question-audit/bulk', [QuestionAuditController::class, 'bulk']);

$router->get(
    "/question-inspector",
    [QuestionInspectorController::class, "index"]
);

$router->get('/developer/academic-review', [AcademicReviewController::class, 'index']);
$router->get('/developer/question-reports', [QuestionIssueReportsController::class, 'index']);
$router->post('/developer/question-reports/update', [QuestionIssueReportsController::class, 'update']);
$router->get('/developer/academic-review/proposal', [AcademicReviewController::class, 'proposal']);
$router->post('/developer/academic-review/assign', [AcademicReviewController::class, 'assign']);
$router->post('/developer/academic-review/start', [AcademicReviewController::class, 'start']);
$router->post('/developer/academic-review/decision', [AcademicReviewController::class, 'decision']);
$router->post('/developer/academic-review/source-review', [AcademicReviewController::class, 'sourceReview']);
$router->post('/developer/academic-review/taxonomy', [AcademicReviewController::class, 'taxonomy']);
$router->post('/developer/academic-review/taxonomy-proposal', [AcademicReviewController::class, 'taxonomyProposal']);
$router->post('/developer/academic-review/study-link', [AcademicReviewController::class, 'studyLink']);
$router->post('/developer/academic-review/revision', [AcademicReviewController::class, 'revision']);
$router->post('/developer/academic-review/import', [AcademicReviewController::class, 'import']);

$router->get(
    "/coverage",
    [CoverageController::class, "index"]
);

$router->get(
    "/taxonomy",
    [TaxonomyController::class, "index"]
);

$router->post(
    "/taxonomy/rebuild",
    [TaxonomyController::class, "rebuild"]
);

$router->get(
    "/metadata-repair",
    [MetadataRepairController::class, "index"]
);

$router->get(
    "/blueprints",
    [BlueprintController::class, "index"]
);

$router->get(
    "/blueprints/create",
    [BlueprintController::class, "create"]
);

$router->post(
    "/blueprints/save",
    [BlueprintController::class, "save"]
);

$router->get(
    "/blueprint-health",
    [BlueprintHealthController::class, "index"]
);
}
