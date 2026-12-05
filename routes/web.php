<?php

use App\Http\Controllers\AskPulseIqController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentInboxController;
use App\Http\Controllers\DocumentMigrationController;
use App\Http\Controllers\DocumentSearchController;
use App\Http\Controllers\NonconformanceController;
use App\Http\Controllers\QualityAccessController;
use App\Http\Controllers\QualityAiController;
use App\Http\Controllers\QualityAssetController;
use App\Http\Controllers\QualityAuditController;
use App\Http\Controllers\QualityCustomerController;
use App\Http\Controllers\QualityReportController;
use App\Http\Controllers\QualityRiskController;
use App\Http\Controllers\QualitySupplierController;
use App\Http\Controllers\QualityWorkflowController;
use App\Http\Controllers\SavedQualityReportController;
use App\Http\Controllers\TrainingController;
use App\Models\ControlledDocument;
use App\Models\Nonconformance;
use App\Models\QualityAsset;
use App\Models\QualityAudit;
use App\Models\QualityCustomer;
use App\Models\QualityRisk;
use App\Models\QualitySupplier;
use App\Models\TrainingRecord;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::prefix('admin/users')->name('quality-access.')->can('manage-quality-access')->controller(QualityAccessController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::patch('{member}', 'update')->name('update');
    });

    Route::prefix('admin/migration')->name('document-migration.')->can('manage-quality-access')
        ->controller(DocumentMigrationController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('preview', 'preview')->middleware('throttle:6,1')->name('preview');
        });

    Route::prefix('admin/ai')->name('quality-ai.')->can('manage-quality-ai')
        ->controller(QualityAiController::class)->group(function () {
            Route::get('/', 'edit')->name('edit');
            Route::patch('/', 'update')->name('update');
            Route::post('test', 'test')->middleware('throttle:10,1')->name('test');
            Route::post('models', 'pull')->middleware('throttle:5,1')->name('pull');
        });

    Route::prefix('admin/workflows')->name('quality-workflow.')->can('manage-quality-workflow')
        ->controller(QualityWorkflowController::class)->group(function () {
            Route::get('/', 'edit')->name('edit');
            Route::patch('/', 'update')->name('update');
        });

    Route::prefix('reports')->name('reports.')->can('view-quality-reports')->controller(QualityReportController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('summary.csv', 'summary')->name('summary');
        Route::get('open-work.csv', 'work')->name('work');
        Route::get('records/{module}', 'records')->name('records');
        Route::get('records/{module}/export.csv', 'recordsExport')->name('records-export');
        Route::get('audits/{audit}/evidence.csv', 'evidence')->name('evidence');
        Route::post('saved', [SavedQualityReportController::class, 'store'])->name('saved.store');
        Route::delete('saved/{report}', [SavedQualityReportController::class, 'destroy'])->whereNumber('report')->name('saved.destroy');
    });

    Route::resource('suppliers', QualitySupplierController::class)
        ->only(['index', 'store', 'show'])
        ->middleware('can:viewAny,'.QualitySupplier::class)
        ->middlewareFor('store', 'can:manage,'.QualitySupplier::class);
    Route::prefix('suppliers')->name('suppliers.')->can('viewAny', QualitySupplier::class)
        ->controller(QualitySupplierController::class)->group(function () {
            Route::can('manage', QualitySupplier::class)->group(function () {
                Route::patch('{supplier}', 'update')->name('update');
                Route::post('{supplier}/assessments', 'assess')->name('assess');
                Route::post('{supplier}/defects', 'raiseDefect')->name('raise-defect');
            });
        });

    Route::resource('customers', QualityCustomerController::class)
        ->only(['index', 'store', 'show'])
        ->middleware('can:viewAny,'.QualityCustomer::class);
    Route::prefix('customers')->name('customers.')->scopeBindings()->can('viewAny', QualityCustomer::class)
        ->controller(QualityCustomerController::class)->group(function () {
            Route::patch('{customer}', 'update')->name('update');
            Route::post('{customer}/feedback', 'logFeedback')->name('log-feedback');
            Route::get('{customer}/feedback/{feedback}', 'feedback')->name('feedback');
            Route::post('{customer}/feedback/{feedback}/respond', 'respond')->name('respond');
            Route::post('{customer}/feedback/{feedback}/raise-complaint', 'raiseComplaint')->name('raise-complaint');
            Route::post('{customer}/feedback/{feedback}/close', 'close')->name('close');
        });

    Route::resource('training', TrainingController::class)
        ->only(['index', 'store', 'show'])
        ->middleware('can:viewAny,'.TrainingRecord::class)
        ->middlewareFor('store', 'can:assign,'.TrainingRecord::class);
    Route::prefix('training')->name('training.')->can('viewAny', TrainingRecord::class)
        ->controller(TrainingController::class)->group(function () {
            Route::post('{training}/submit', 'submit')->name('submit');
            Route::post('{training}/review', 'review')->name('review');
        });

    Route::resource('assets', QualityAssetController::class)
        ->only(['index', 'store', 'show'])
        ->middleware('can:viewAny,'.QualityAsset::class)
        ->middlewareFor('store', 'can:manage,'.QualityAsset::class);
    Route::prefix('assets')->name('assets.')->scopeBindings()->can('viewAny', QualityAsset::class)
        ->controller(QualityAssetController::class)->group(function () {
            Route::post('{asset}/services', 'schedule')->can('manage', QualityAsset::class)->name('schedule');
            Route::post('{asset}/services/{service}/reassign', 'reassign')->can('manage', QualityAsset::class)->name('reassign');
            Route::post('{asset}/services/{service}/complete', 'complete')->name('complete');
        });

    Route::resource('audits', QualityAuditController::class)
        ->only(['index', 'store', 'show'])
        ->middleware('can:viewAny,'.QualityAudit::class)
        ->middlewareFor('store', 'can:schedule,'.QualityAudit::class);
    Route::prefix('audits')->name('audits.')->scopeBindings()->can('viewAny', QualityAudit::class)
        ->controller(QualityAuditController::class)->group(function () {
            Route::post('{audit}/schedule', 'reschedule')->can('schedule', QualityAudit::class)->name('reschedule');
            Route::post('{audit}/checks/{check}/answer', 'answer')->name('answer');
            Route::post('{audit}/checks/{check}/raise-finding', 'raiseFinding')->name('raise-finding');
            Route::post('{audit}/close', 'close')->name('close');
        });

    Route::resource('risks', QualityRiskController::class)
        ->only(['index', 'store', 'show'])
        ->middleware('can:viewAny,'.QualityRisk::class);
    Route::prefix('risks')->name('risks.')->scopeBindings()->can('viewAny', QualityRisk::class)
        ->controller(QualityRiskController::class)->group(function () {
            Route::post('{risk}/mitigations', 'assign')->name('assign');
            Route::post('{risk}/mitigations/{mitigation}/reassign', 'reassign')->name('reassign');
            Route::post('{risk}/mitigations/{mitigation}/complete', 'complete')->name('complete');
            Route::post('{risk}/review', 'review')->name('review');
        });

    Route::resource('nonconformances', NonconformanceController::class)
        ->only(['index', 'store', 'show'])
        ->middleware('can:viewAny,'.Nonconformance::class);
    Route::prefix('nonconformances')->name('nonconformances.')->scopeBindings()
        ->can('viewAny', Nonconformance::class)->controller(NonconformanceController::class)->group(function () {
            Route::prefix('{nonconformance}')->group(function () {
                Route::post('actions/{action}/complete', 'complete')->name('complete');
                Route::post('verify', 'verify')->name('verify');

                Route::can('manage', Nonconformance::class)->group(function () {
                    Route::post('investigate', 'investigate')->name('investigate');
                    Route::post('actions', 'assign')->name('assign');
                    Route::post('actions/{action}/reassign', 'reassign')->name('reassign');
                    Route::post('request-verification', 'requestVerification')->name('request-verification');
                });
            });
        });

    Route::prefix('documents')->name('documents.')->scopeBindings()->can('viewAny', ControlledDocument::class)->group(function () {
        Route::get('bulk-upload', [DocumentController::class, 'bulk'])->name('bulk');
        Route::post('bulk-upload', [DocumentController::class, 'bulkStore'])->middleware('throttle:90,1')->name('bulk-store');
        Route::get('ask', [AskPulseIqController::class, 'index'])->name('ask');
        Route::post('ask', [AskPulseIqController::class, 'answer'])->middleware('throttle:8,1')->name('answer');
        Route::get('search', [DocumentSearchController::class, 'index'])->middleware('throttle:30,1')->name('search');
        Route::post('search/reindex', [DocumentSearchController::class, 'reindex'])->can('manage-quality-ai')->middleware('throttle:4,1')->name('reindex');
        Route::get('inbox', [DocumentInboxController::class, 'index'])->name('inbox');
        Route::post('inbox/read', [DocumentInboxController::class, 'readAll'])->name('read-all');
        Route::prefix('{document}/revisions/{revision}/training')->name('training.')
            ->can('assign', TrainingRecord::class)->controller(TrainingController::class)->group(function () {
                Route::get('create', 'createForRevision')->name('create');
                Route::post('/', 'storeForRevision')->name('store');
            });
        Route::prefix('{document}/revisions/{revision}')->controller(DocumentController::class)->group(function () {
            Route::post('replace', 'revise')->name('revise');
            Route::post('submit', 'submit')->name('submit');
            Route::post('withdraw', 'withdraw')->name('withdraw');
            Route::post('review', 'decide')->name('decide');
            Route::post('publish', 'publish')->name('publish');
            Route::post('distribute', 'distribute')->name('distribute');
            Route::post('acknowledge', 'acknowledge')->name('acknowledge');
            Route::get('download', 'download')->name('download');
        });
    });

    Route::resource('documents', DocumentController::class)
        ->only(['index', 'store', 'show'])
        ->middleware('can:viewAny,'.ControlledDocument::class);
});

require __DIR__.'/settings.php';
