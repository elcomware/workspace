<?php

use Illuminate\Support\Facades\Route;
use Modules\Integrations\Http\Controllers\HubSpotConnectionController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/integrations/connections/hubspot')
    ->name('integrations.connections.hubspot.')
    ->group(function (): void {
        Route::get('/', [HubSpotConnectionController::class, 'status'])->name('status');
        Route::post('/connect', [HubSpotConnectionController::class, 'connect'])->middleware('throttle:5,1')->name('connect');
        Route::delete('/', [HubSpotConnectionController::class, 'disconnect'])->middleware('throttle:10,1')->name('disconnect');
    });

Route::get('/integrations/connections/hubspot/callback', [HubSpotConnectionController::class, 'callback'])
    ->middleware('throttle:20,1')->name('integrations.connections.hubspot.callback');
