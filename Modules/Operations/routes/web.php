<?php

use Illuminate\Support\Facades\Route;
use Modules\Operations\Http\Controllers\OperationsController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/operations')
    ->name('operations.')
    ->group(function (): void {
        Route::get('/', [OperationsController::class, 'index'])->name('index');
        Route::post('/orders', [OperationsController::class, 'storeOrder'])->name('orders.store');
    });
