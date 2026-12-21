<?php

use Illuminate\Support\Facades\Route;
use Modules\Integrations\Http\Controllers\IntegrationsController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/integrations')
    ->name('integrations.')
    ->group(function (): void {
        Route::get('/', [IntegrationsController::class, 'index'])->name('index');
        Route::post('/', [IntegrationsController::class, 'storeIntegration'])->name('store');
        Route::post('/sync-events', [IntegrationsController::class, 'storeSyncEvent'])->name('sync-events.store');
        Route::post('/outbox', [IntegrationsController::class, 'storeOutbox'])->name('outbox.store');
        Route::post('/channels/{provider}/toggle', [IntegrationsController::class, 'toggleChannel'])->whereAlpha('provider')->name('channels.toggle');
        Route::post('/channels/{provider}/test', [IntegrationsController::class, 'testChannel'])->whereAlpha('provider')->middleware('throttle:30,1')->name('channels.test');
        Route::post('/external-tasks', [IntegrationsController::class, 'linkTask'])->name('external-tasks.store');
    });
