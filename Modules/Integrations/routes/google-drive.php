<?php

use Illuminate\Support\Facades\Route;
use Modules\Integrations\Http\Controllers\GoogleDriveConnectionController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/integrations/connections/google')
    ->name('integrations.connections.google.')
    ->group(function (): void {
        Route::get('/', [GoogleDriveConnectionController::class, 'status'])->name('status');
        Route::post('/connect', [GoogleDriveConnectionController::class, 'connect'])->middleware('throttle:5,1')->name('connect');
        Route::delete('/', [GoogleDriveConnectionController::class, 'disconnect'])->middleware('throttle:10,1')->name('disconnect');
    });

Route::get('/integrations/connections/google/callback', [GoogleDriveConnectionController::class, 'callback'])
    ->middleware('throttle:20,1')->name('integrations.connections.google.callback');
