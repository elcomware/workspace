<?php

use Illuminate\Support\Facades\Route;
use Modules\Operations\Http\Controllers\OperationsController;
use Modules\Operations\Http\Controllers\ProcessHealthController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/operations')
    ->name('operations.')
    ->group(function (): void {
        Route::get('/', [OperationsController::class, 'index'])->name('index');
        Route::get('/process-health', ProcessHealthController::class)->name('process-health');
        Route::post('/orders', [OperationsController::class, 'storeOrder'])->name('orders.store');
    });
