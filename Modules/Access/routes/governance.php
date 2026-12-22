<?php

use Illuminate\Support\Facades\Route;
use Modules\Access\Http\Controllers\GovernanceReviewCalendarController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/access/review-calendar')
    ->name('access.review-calendar.')
    ->group(function (): void {
        Route::get('/', [GovernanceReviewCalendarController::class, 'index'])->name('index');
        Route::post('/items', [GovernanceReviewCalendarController::class, 'create'])->name('items.store');
        Route::post('/items/{item}/revisions', [GovernanceReviewCalendarController::class, 'reschedule'])->whereNumber('item')->name('items.reschedule');
        Route::post('/items/{item}/withdraw', [GovernanceReviewCalendarController::class, 'withdraw'])->whereNumber('item')->name('items.withdraw');
        Route::post('/items/{item}/complete', [GovernanceReviewCalendarController::class, 'complete'])->whereNumber('item')->name('items.complete');
    });
