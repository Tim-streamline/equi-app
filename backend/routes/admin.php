<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\ChunkedMediaUploadController;
use App\Http\Controllers\Admin\CommunityController;
use App\Http\Controllers\Admin\CreditController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DataExportController;
use App\Http\Controllers\Admin\HorseController;
use App\Http\Controllers\Admin\IngredientController;
use App\Http\Controllers\Admin\IntakeBookingController;
use App\Http\Controllers\Admin\IntakeQuestionnaireController;
use App\Http\Controllers\Admin\LibraryCategoryController;
use App\Http\Controllers\Admin\LibraryFilterGroupController;
use App\Http\Controllers\Admin\LibraryItemController;
use App\Http\Controllers\Admin\MediaAssetController;
use App\Http\Controllers\Admin\ModerationReportController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\NovaController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\PlusPageController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProtocolController;
use App\Http\Controllers\Admin\ProtocolEvaluationController;
use App\Http\Controllers\Admin\ProtocolMeasureController;
use App\Http\Controllers\Admin\ProtocolSettingsController;
use App\Http\Controllers\Admin\ScanResultController;
use App\Http\Controllers\Admin\SeasonalTipController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SubscriptionController;
use App\Http\Controllers\Admin\SyncHealthController;
use App\Http\Controllers\Admin\TherapistController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\IntakeAttachmentController;
use App\Http\Controllers\LibraryAttachmentController;
use App\Support\ProtocolMeasures;
use Illuminate\Support\Facades\Route;

/*
 * Admin console. Mounted at /admin with the `admin.` name prefix and the
 * `web` middleware group (see bootstrap/app.php). Everything except the login
 * screen sits behind the `admin` auth guard.
 */

// Guest auth.
Route::get('login', [AuthController::class, 'showLogin'])->name('login');
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:admin-login')->name('login.attempt');

Route::middleware('auth:admin')->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::patch('bookings/{booking}/review', [IntakeBookingController::class, 'review'])->name('bookings.review');
    Route::get('intake-media/{attachment}', [IntakeAttachmentController::class, 'admin'])->whereUuid('attachment')->name('intake-media');
    Route::get('horses/{horse}/evaluations/{protocol}.pdf', [ProtocolEvaluationController::class, 'pdf'])->name('horses.evaluation-pdf');
    Route::post('horses/{horse}/evaluations/{protocol}/advice', [ProtocolEvaluationController::class, 'advice'])->name('horses.evaluation-advice');
    Route::get('evaluation-photos/{photo}', [\App\Http\Controllers\ProtocolEvaluationPhotoController::class, 'admin'])->whereUuid('photo')->name('evaluation-photos');
    Route::middleware('admin.role:admin')->prefix('evaluation-questions')->group(function () {
        Route::get('/', [ProtocolEvaluationController::class, 'index']);
        Route::put('settings', [ProtocolEvaluationController::class, 'updateSettings']);
        Route::put('offer', [ProtocolEvaluationController::class, 'updateOffer']);
        Route::post('/', [ProtocolEvaluationController::class, 'store']);
        Route::put('{question}', [ProtocolEvaluationController::class, 'update']);
        Route::delete('{question}', [ProtocolEvaluationController::class, 'destroy']);
    });

    // ---- Support console: users, horses ---------------------------------
    Route::controller(UserController::class)->prefix('users')->as('users.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{user}', 'show')->name('show');
        Route::get('{user}/edit', 'edit')->name('edit');
        Route::put('{user}', 'update')->name('update');
        Route::post('{user}/disable', 'disable')->name('disable');
        Route::post('{user}/restore', 'restore')->name('restore');
        Route::post('{user}/reset-password', 'resetPassword')->name('reset-password');
        Route::post('{user}/restrict', 'restrict')->name('restrict');
        Route::post('{user}/test-user', 'setTestUser')->name('test-user')->middleware('admin.role:admin');
        Route::post('{user}/data-export', 'requestExport')->name('data-export');
    });

    Route::controller(HorseController::class)->prefix('horses')->as('horses.')->group(function () {
        Route::get('{horse}/deletion-preview', 'deletionPreview')->name('deletion-preview');
        Route::delete('{horse}', 'destroy')->name('destroy');
        Route::get('/', 'index')->name('index');
        Route::get('{horse}', 'show')->name('show');
        Route::put('{horse}', 'update')->name('update');
        Route::post('{horse}/archive', 'archive')->name('archive');
        Route::post('{horse}/restore', 'restore')->name('restore');
    });

    // ---- Therapists ------------------------------------------------------
    Route::post('therapists/{therapist}/archive', [TherapistController::class, 'archive'])->name('therapists.archive')->middleware('admin.role:admin,therapist_admin');
    Route::post('therapists/{therapist}/restore', [TherapistController::class, 'restore'])->name('therapists.restore')->middleware('admin.role:admin,therapist_admin');
    Route::resource('therapists', TherapistController::class)
        ->except(['create', 'show'])
        ->middleware('admin.role:admin,therapist_admin');

    // ---- Content / CMS ---------------------------------------------------
    Route::middleware('admin.role:content_editor')->group(function () {
        Route::get('plus-page', [PlusPageController::class, 'index'])->name('plus-page.index');
        Route::post('plus-page', [PlusPageController::class, 'update'])->name('plus-page.update');
        // Media upload/delete must be declared before the library resource so
        // `library/media` isn't shadowed by the `library/{library}` binding.
        Route::post('library/media/chunks', [ChunkedMediaUploadController::class, 'store'])->name('library.media.chunks.store');
        Route::patch('library/media/chunks/{upload}', [ChunkedMediaUploadController::class, 'update'])->name('library.media.chunks.update');
        Route::match(['HEAD'], 'library/media/chunks/{upload}', [ChunkedMediaUploadController::class, 'offset'])->name('library.media.chunks.offset');
        Route::get('library/media/chunks/{upload}/asset', [ChunkedMediaUploadController::class, 'asset'])->name('library.media.chunks.asset');
        Route::delete('library/media/chunks', [ChunkedMediaUploadController::class, 'destroy'])->name('library.media.chunks.destroy');
        Route::post('library/media', [MediaAssetController::class, 'store'])->name('library.media.store');
        Route::delete('library/media/{medium}', [MediaAssetController::class, 'destroy'])->name('library.media.destroy');
        Route::get('library/attachments/{attachment}', [LibraryAttachmentController::class, 'admin'])->whereUuid('attachment')->name('library.attachments.show');
        Route::post('library/{library}/unpublish', [LibraryItemController::class, 'unpublish'])->whereUuid('library')->name('library.unpublish');
        Route::patch('library/{library}/order', [LibraryItemController::class, 'updateOrder'])->whereUuid('library')->name('library.order');
        Route::patch('library/{library}/move', [LibraryItemController::class, 'move'])->whereUuid('library')->name('library.move');
        Route::resource('library', LibraryItemController::class)->except('show');
        Route::resource('library-filter-groups', LibraryFilterGroupController::class)->only(['store', 'update']);
        Route::resource('library-categories', LibraryCategoryController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('seasonal-tips', SeasonalTipController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('nova/test', [NovaController::class, 'test'])->middleware('throttle:30,1')->name('nova.test');
        Route::resource('nova', NovaController::class)->only(['index', 'store', 'update', 'destroy']);
    });

    // ---- Content: protocol measure library ----------------------------------
    Route::middleware('admin.role:admin,content_editor')->group(function () {
        Route::redirect('protocol-settings/advice', '/admin/protocol-measures')->name('protocol-advice-settings.index');
        Route::controller(ProtocolMeasureController::class)->prefix('protocol-measures')->as('protocol-measures.')->group(function () {
            $category = ProtocolMeasures::keys();
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('{category}/{measure}', 'update')->whereIn('category', $category)->whereUuid('measure')->name('update');
            Route::delete('{category}/{measure}', 'destroy')->whereIn('category', $category)->whereUuid('measure')->name('destroy');
            Route::patch('{category}/{measure}/move', 'move')->whereIn('category', $category)->whereUuid('measure')->name('move');
            Route::post('{category}/{measure}/archive', 'archive')->whereIn('category', $category)->whereUuid('measure')->name('archive');
            Route::post('{category}/{measure}/restore', 'restore')->whereIn('category', $category)->whereUuid('measure')->name('restore');
        });
    });

    // ---- Scanner: products, ingredients, results ------------------------
    Route::middleware('admin.role:admin,content_editor')->prefix('feed-scanner')->as('feed-scanner.')->controller(\App\Http\Controllers\Admin\FeedCatalogController::class)->group(function () {
        Route::get('submissions/{submission}/photos/{photo}', 'submissionPhoto')->whereUuid(['submission', 'photo']);
        Route::post('submissions/{submission}/retry', 'retrySubmission')->whereUuid('submission')->middleware('throttle:10,60,feed-scan-admin-retry:');
        Route::get('/', 'overview')->name('overview');
        Route::get('knowledge', 'knowledge')->name('knowledge');
        Route::get('settings', 'rules')->name('settings');
        Route::put('analysis-prompts/{type}', 'saveAnalysisPrompt');
        Route::post('submissions/{submission}/photos/{photo}/analyse', 'retryPhotoAnalysis')->whereUuid(['submission', 'photo'])->middleware('throttle:20,1');
        Route::get('ingredients', 'ingredients')->name('ingredients');
        Route::post('ingredients', 'saveIngredient');
        Route::put('ingredients/{ingredient}', 'saveIngredient');
        Route::post('ingredients/{ingredient}/publish', 'publishIngredient');
        Route::post('ingredients/{ingredient}/archive', 'archiveIngredient');
        Route::delete('ingredients/{ingredient}', 'removeIngredient');
        Route::post('ingredients/{ingredient}/restore', 'restoreIngredient');
        Route::get('products', 'products')->name('products');
        Route::post('products/prefill', 'prefillProduct')->middleware('throttle:20,1');
        Route::post('products', 'saveProduct');
        Route::put('products/{product}', 'saveProduct');
        Route::post('products/{product}/review', 'reviewProduct');
        Route::post('products/{product}/archive', 'archiveProduct');
        Route::delete('products/{product}', 'deleteProduct');
        Route::post('versions/{version}/attachments', 'upload');
        Route::get('attachments/{attachment}', 'attachment');
        Route::get('rules', 'rules')->name('rules');
        Route::post('cards', 'saveCard');
        Route::put('cards/{card}', 'saveCard');
        Route::post('profiles/{profile}/rules', 'saveRules')->whereUuid('profile');
        Route::post('profiles/{profile}/publish', 'publishRules')->whereUuid('profile');
    });
    Route::middleware('admin.role:admin,content_editor')->prefix('feed-scanner')->controller(\App\Http\Controllers\Admin\FeedAssessmentController::class)->group(function () {
        Route::post('products/{product}/assess', 'calculate');
        Route::post('assessments/{assessment}/correct', 'correct');
    });
    Route::resource('products', ProductController::class)->except(['create', 'show'])->middleware('admin.role:admin');
    Route::resource('ingredients', IngredientController::class)->except(['create', 'show'])->middleware('admin.role:admin');
    Route::controller(ScanResultController::class)->prefix('scans')->as('scans.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{scan}', 'show')->name('show');
        Route::post('{scan}/flag', 'flag')->name('flag');
        Route::delete('{scan}', 'destroy')->name('destroy');
    });

    // ---- Community moderation -------------------------------------------
    Route::middleware('admin.role:moderator,therapist_admin')->group(function () {
        Route::get('community/media/{media}', [App\Http\Controllers\CommunityController::class, 'adminMedia'])->whereUuid('media')->name('community.media');
        Route::controller(CommunityController::class)->prefix('community')->as('community.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('post/{post}', 'show')->name('show');
            Route::post('post/{post}/moderate', 'moderatePost')->name('post.moderate');
            Route::delete('post/{post}', 'destroyPost')->name('post.destroy');
            Route::post('reply/{reply}/moderate', 'moderateReply')->name('reply.moderate');
            Route::delete('reply/{reply}', 'destroyReply')->name('reply.destroy');
            Route::post('post/{post}/expert-reply', 'expertReply')->name('post.expert-reply');
            Route::post('post/{post}/recount', 'recount')->name('post.recount');
        });
        Route::controller(ModerationReportController::class)->prefix('reports')->as('reports.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('{report}/resolve', 'resolve')->name('resolve');
        });
    });

    // ---- Intake bookings -------------------------------------------------
    Route::controller(IntakeBookingController::class)->prefix('bookings')->as('bookings.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{booking}', 'show')->name('show');
        Route::get('{booking}/answers.pdf', 'answersPdf')->name('answers-pdf');
        Route::delete('{booking}', 'destroy')->name('destroy');
        Route::post('{booking}/protocols', 'createProtocol')->whereUuid('booking')->name('protocols.store');
        Route::post('{booking}/status', 'updateStatus')->name('status');
        Route::put('{booking}', 'update')->name('update');
    });

    // ---- Billing ---------------------------------------------------------
    Route::middleware('admin.role:billing')->group(function () {
        Route::get('credits', [CreditController::class, 'index'])->name('credits.index');
        Route::put('credits/settings', [CreditController::class, 'settings'])->name('credits.settings');
        Route::post('credits/bundles', [CreditController::class, 'bundle'])->name('credits.bundles.store');
        Route::put('credits/bundles/{bundle}', [CreditController::class, 'bundle'])->whereUuid('bundle')->name('credits.bundles.update');

        Route::resource('plans', PlanController::class)->except(['create', 'show']);
        Route::controller(SubscriptionController::class)->prefix('subscriptions')->as('subscriptions.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('{subscription}', 'show')->name('show');
            Route::put('{subscription}', 'update')->name('update');
        });
        Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
    });

    // ---- Protocols -------------------------------------------------------
    Route::controller(ProtocolController::class)->prefix('protocols')->as('protocols.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('bulk', 'bulk')->name('bulk')->middleware('admin.role:admin,therapist_admin');
        Route::post('preview', 'preview')->name('preview');
        Route::get('{protocol}/copy-targets', 'copyTargets')->whereUuid('protocol')->name('copy-targets');
        Route::post('{protocol}/copy', 'copy')->whereUuid('protocol')->name('copy');
        Route::post('{protocol}/preview', 'preview')->name('preview-existing');
        Route::get('{protocol}/edit', 'edit')->name('edit');
        Route::put('{protocol}', 'update')->name('update');
        Route::get('{protocol}', 'show')->name('show');
        Route::post('{protocol}/status', 'updateStatus')->name('status');
    });

    // ---- Operations ------------------------------------------------------
    Route::get('exports', [DataExportController::class, 'index'])->name('exports.index');
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('sync-health', [SyncHealthController::class, 'index'])->name('sync-health.index');
    Route::get('audit-log', [AuditLogController::class, 'index'])
        ->middleware('admin.role:admin')->name('audit.index');

    // ---- Settings: admin users ------------------------------------------
    Route::middleware('admin.role:admin')->group(function () {
        Route::controller(IntakeQuestionnaireController::class)->prefix('intake-questionnaire')->as('intake-questionnaire.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::put('{intakeQuestionnaire}', 'updateQuestionnaire')->name('update');
            Route::post('sections', 'storeSection')->name('sections.store');
            Route::put('sections/{intakeSection}', 'updateSection')->name('sections.update');
            Route::delete('sections/{intakeSection}', 'destroySection')->name('sections.destroy');
            Route::post('fields', 'storeField')->name('fields.store');
            Route::put('fields/{intakeField}', 'updateField')->name('fields.update');
            Route::delete('fields/{intakeField}', 'destroyField')->name('fields.destroy');
        });

        Route::post('protocol-settings/dose-buildups', [\App\Http\Controllers\Admin\DoseBuildupController::class, 'store'])->name('dose-buildups.store');
        Route::put('protocol-settings/dose-buildups/{doseBuildup}', [\App\Http\Controllers\Admin\DoseBuildupController::class, 'update'])->name('dose-buildups.update');

        Route::controller(ProtocolSettingsController::class)->prefix('protocol-settings')->as('protocol-settings.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('templates', 'storeTemplate')->name('templates.store');
            Route::post('templates/{protocolTemplate}/duplicate', 'duplicateTemplate')->name('templates.duplicate');
            Route::put('templates/{protocolTemplate}', 'updateTemplate')->name('templates.update');
            Route::delete('templates/{protocolTemplate}', 'destroyTemplate')->name('templates.destroy');
            Route::post('phases', 'storePhase')->name('phases.store');
            Route::post('phases/{protocolTemplatePhase}/duplicate', 'duplicatePhase')->name('phases.duplicate');
            Route::put('phases/{protocolTemplatePhase}', 'updatePhase')->name('phases.update');
            Route::patch('phases/{protocolTemplatePhase}/order', 'movePhase')->name('phases.order');
            Route::delete('phases/{protocolTemplatePhase}', 'destroyPhase')->name('phases.destroy');
            Route::post('phases/{protocolTemplatePhase}/weeks', 'storeWeek')->name('weeks.store');
            Route::delete('weeks/{protocolTemplatePhaseWeek}', 'destroyWeek')->name('weeks.destroy');
            Route::post('supplements', 'storeSupplement')->name('supplements.store');
            Route::put('supplements/{supplement}', 'updateSupplement')->name('supplements.update');
            Route::delete('supplements/{supplement}', 'destroySupplement')->name('supplements.destroy');
            Route::put('supplements/{supplement}/weeks/{protocolTemplatePhaseWeek}', 'storeSupplementWeek')->name('supplement-weeks.store');
            Route::delete('supplements/{supplement}/weeks/{protocolTemplatePhaseWeek}', 'destroySupplementWeek')->name('supplement-weeks.destroy');
        });

        Route::controller(SettingsController::class)->prefix('settings')->as('settings.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('admins', 'storeAdmin')->name('admins.store');
            Route::put('admins/{admin}', 'updateAdmin')->name('admins.update');
            Route::delete('admins/{admin}', 'destroyAdmin')->name('admins.destroy');
        });
    });
});
