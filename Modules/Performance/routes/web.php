<?php

use Illuminate\Support\Facades\Route;
use Modules\Performance\Http\Controllers\AnnualReviewController;
use Modules\Performance\Http\Controllers\PerformanceController;
use Modules\Performance\Http\Controllers\QuestionnaireModerationController;
use Modules\Performance\Http\Controllers\QuestionnaireReassignmentController;
use Modules\Performance\Http\Controllers\QuestionnaireResultController;
use Modules\Performance\Http\Controllers\QuestionnaireWorkbenchController;
use Modules\Performance\Http\Controllers\ReviewTemplateController;
use Modules\Performance\Http\Controllers\TalentMatrixController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/performance')
    ->name('performance.')
    ->group(function (): void {
        Route::get('/', [PerformanceController::class, 'index'])->name('index');
        Route::get('/review-roster', [PerformanceController::class, 'reviewRoster'])->name('reviews.roster');
        Route::post('/review-roster', [PerformanceController::class, 'confirmRoster'])->name('reviews.roster.confirm');
        Route::prefix('questionnaires')->name('questionnaires.')->controller(QuestionnaireWorkbenchController::class)->group(function (): void {
            Route::get('/manage', 'manage')->name('manage');
            Route::get('/manage/development-matrix', [TalentMatrixController::class, 'index'])->middleware('throttle:60,1')->name('matrix.index');
            Route::get('/manage/moderation', [QuestionnaireModerationController::class, 'index'])->name('moderation.index');
            Route::post('/manage/moderation/policy', [QuestionnaireModerationController::class, 'policy'])->name('moderation.policy');
            Route::get('/results', [QuestionnaireResultController::class, 'index'])->name('results.index');
            Route::get('/results/{target}', [QuestionnaireResultController::class, 'show'])->where('target', '[1-9][0-9]{0,17}')->name('results.show');
            Route::post('/results/{target}/acknowledge', [QuestionnaireResultController::class, 'acknowledge'])->where('target', '[1-9][0-9]{0,17}')->middleware('throttle:10,1')->name('results.acknowledge');
            Route::post('/manage/moderation/publish', [QuestionnaireResultController::class, 'publish'])->middleware('throttle:10,1')->name('moderation.publish');
            Route::post('/manage/moderation/record', [QuestionnaireModerationController::class, 'record'])->name('moderation.record');
            Route::get('/manage/assignments', [QuestionnaireReassignmentController::class, 'index'])->name('reassignment.index');
            Route::get('/manage/assignments/{assignment}/reassign', [QuestionnaireReassignmentController::class, 'detail'])->where('assignment', '[1-9][0-9]{0,17}')->name('reassignment.detail');
            Route::post('/manage/assignments/{assignment}/reassign', [QuestionnaireReassignmentController::class, 'replace'])->where('assignment', '[1-9][0-9]{0,17}')->name('reassignment.replace');
            Route::post('/manage/cycles', 'createCycle')->name('cycle');
            Route::post('/manage/confirm', 'confirm')->name('confirm');
            Route::post('/manage/launch', 'launch')->name('launch');
            Route::get('/assignments', 'assignments')->name('assignments');
            Route::get('/assignments/{assignment}', 'assignment')->where('assignment', '[1-9][0-9]{0,17}')->name('assignment');
            Route::post('/assignments/{assignment}', 'submit')->where('assignment', '[1-9][0-9]{0,17}')->name('submit');
        });
        Route::get('/templates', [ReviewTemplateController::class, 'index'])->name('templates.index');
        Route::post('/templates/preview-answer', [ReviewTemplateController::class, 'previewAnswer'])->name('templates.preview-answer');
        Route::post('/templates', [ReviewTemplateController::class, 'store'])->name('templates.store');
        Route::put('/templates/{template}', [ReviewTemplateController::class, 'update'])->whereNumber('template')->name('templates.update');
        Route::post('/templates/{template}/publish', [ReviewTemplateController::class, 'publish'])->whereNumber('template')->name('templates.publish');
        Route::post('/cycles', [PerformanceController::class, 'storeCycle'])->name('cycles.store');
        Route::post('/reviews', [AnnualReviewController::class, 'store'])->name('reviews.store');
        Route::post('/reviews/{appraisal}/evidence', [AnnualReviewController::class, 'evidence'])->whereNumber('appraisal')->name('reviews.evidence');
        Route::get('/reviews/{appraisal}/evidence/{evidence}', [AnnualReviewController::class, 'download'])->whereNumber(['appraisal', 'evidence'])->name('reviews.evidence.download');
        Route::post('/reviews/{appraisal}/assessments', [AnnualReviewController::class, 'assess'])->whereNumber('appraisal')->name('reviews.assess');
        Route::post('/reviews/{appraisal}/decisions', [AnnualReviewController::class, 'release'])->whereNumber('appraisal')->name('reviews.release');
        Route::post('/reviews/{appraisal}/acknowledge', [AnnualReviewController::class, 'acknowledge'])->whereNumber('appraisal')->name('reviews.acknowledge');
    });
