<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Support\Facades\Route;
use Modules\Integrations\Http\Controllers\PersonalCalendarProvisionController;
use Modules\Integrations\Http\Controllers\PersonalCalendarSharingController;
use Modules\Integrations\Http\Controllers\PersonalGoogleCalendarConnectionController;
use Modules\Integrations\Http\Middleware\ScrubPersonalCalendarCallback;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/integrations/connections/google-calendar')
    ->name('integrations.connections.google-calendar.')
    ->group(function (): void {
        Route::get('/', [PersonalGoogleCalendarConnectionController::class, 'status'])->name('status');
        Route::post('/connect', [PersonalGoogleCalendarConnectionController::class, 'connect'])->middleware('throttle:5,1')->name('connect');
        Route::post('/occurrences/status', [PersonalCalendarSharingController::class, 'status'])->middleware('throttle:60,1')->name('occurrences.status');
        Route::post('/occurrences/{occurrence}/share', [PersonalCalendarSharingController::class, 'share'])->where('occurrence', '[1-9][0-9]{0,17}')->middleware('throttle:20,1')->name('occurrences.share');
        Route::post('/provision', PersonalCalendarProvisionController::class)->middleware('throttle:5,1')->name('provision');
        Route::delete('/', [PersonalGoogleCalendarConnectionController::class, 'disconnect'])->middleware('throttle:5,1')->name('disconnect');
    });

// The credential-bearing callback must never use authentication middleware that remembers an intended URL.
Route::get('/integrations/connections/google-calendar/callback', [PersonalGoogleCalendarConnectionController::class, 'callback'])
    ->withoutMiddleware([HandleInertiaRequests::class, AddLinkHeadersForPreloadedAssets::class])
    ->middleware(ScrubPersonalCalendarCallback::class)
    ->name('integrations.connections.google-calendar.callback');
