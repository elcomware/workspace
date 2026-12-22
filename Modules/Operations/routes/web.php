<?php

use Illuminate\Support\Facades\Route;
use Modules\Operations\Http\Controllers\OperationsController;
use Modules\Operations\Http\Controllers\ProcessHealthController;
use Modules\Operations\Http\Controllers\PurchaseOrderReviewController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/operations')
    ->name('operations.')
    ->group(function (): void {
        Route::get('/', [OperationsController::class, 'index'])->name('index');
        Route::get('/process-health', ProcessHealthController::class)->name('process-health');
        Route::post('/orders/{order}/submit-for-review', [PurchaseOrderReviewController::class, 'submit'])->whereNumber('order')->name('orders.submit-review');
        Route::get('/orders/{order}/review', [PurchaseOrderReviewController::class, 'show'])->whereNumber('order')->name('orders.review');
        Route::post('/orders/{order}/review', [PurchaseOrderReviewController::class, 'decide'])->whereNumber('order')->name('orders.decide-review');
        Route::post('/orders', [OperationsController::class, 'storeOrder'])->name('orders.store');
    });
