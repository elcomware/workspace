<?php

use Illuminate\Support\Facades\Route;
use Modules\Reporting\Http\Controllers\ReportingController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/reporting')
    ->name('reporting.')
    ->group(function (): void {
        Route::get('/', [ReportingController::class, 'index'])->name('index');
        Route::post('/', [ReportingController::class, 'storeReport'])->name('store');
        Route::post('/{report}/run', [ReportingController::class, 'execute'])->whereNumber('report')->name('run');
    });
