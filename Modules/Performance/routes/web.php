<?php

use Illuminate\Support\Facades\Route;
use Modules\Performance\Http\Controllers\AnnualReviewController;
use Modules\Performance\Http\Controllers\PerformanceController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/performance')
    ->name('performance.')
    ->group(function (): void {
        Route::get('/', [PerformanceController::class, 'index'])->name('index');
        Route::get('/review-roster', [PerformanceController::class, 'reviewRoster'])->name('reviews.roster');
        Route::post('/review-roster', [PerformanceController::class, 'confirmRoster'])->name('reviews.roster.confirm');
        Route::post('/cycles', [PerformanceController::class, 'storeCycle'])->name('cycles.store');
        Route::post('/reviews', [AnnualReviewController::class, 'store'])->name('reviews.store');
        Route::post('/reviews/{appraisal}/evidence', [AnnualReviewController::class, 'evidence'])->whereNumber('appraisal')->name('reviews.evidence');
        Route::get('/reviews/{appraisal}/evidence/{evidence}', [AnnualReviewController::class, 'download'])->whereNumber(['appraisal', 'evidence'])->name('reviews.evidence.download');
        Route::post('/reviews/{appraisal}/assessments', [AnnualReviewController::class, 'assess'])->whereNumber('appraisal')->name('reviews.assess');
        Route::post('/reviews/{appraisal}/decisions', [AnnualReviewController::class, 'release'])->whereNumber('appraisal')->name('reviews.release');
        Route::post('/reviews/{appraisal}/acknowledge', [AnnualReviewController::class, 'acknowledge'])->whereNumber('appraisal')->name('reviews.acknowledge');
    });
