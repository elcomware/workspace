<?php

use Illuminate\Support\Facades\Route;
use Modules\Finance\Http\Controllers\ReportingRateRegisterController;
use Modules\Finance\Http\Middleware\EnsureFinanceRead;

Route::middleware(['auth', 'verified', 'org.member', EnsureFinanceRead::class])
    ->prefix('/work/{organization:slug}/finance/settings/reporting-rates')
    ->name('finance.reporting-rates.')
    ->group(function (): void {
        Route::get('/', [ReportingRateRegisterController::class, 'index'])->name('index');
        Route::post('/', [ReportingRateRegisterController::class, 'store'])->name('store');
        Route::post('/entries/{entry}/corrections', [ReportingRateRegisterController::class, 'correct'])->whereNumber('entry')->name('correct');
    });
