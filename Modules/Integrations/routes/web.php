<?php

use Illuminate\Support\Facades\Route;
use Modules\Integrations\Http\Controllers\GitHubCiController;
use Modules\Integrations\Http\Controllers\IntegrationsController;
use Modules\Integrations\Http\Controllers\SlackIntegrationController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/integrations')
    ->name('integrations.')
    ->group(function (): void {
        Route::get('/github/ci', [GitHubCiController::class, 'status'])->name('github.ci.status');
        Route::post('/github/ci', [GitHubCiController::class, 'inspect'])->middleware('throttle:8,1')->name('github.ci.inspect');
        Route::get('/slack/configuration', [SlackIntegrationController::class, 'status'])->name('slack.status');
        Route::put('/slack/configuration', [SlackIntegrationController::class, 'configure'])->name('slack.configure');
        Route::delete('/slack/configuration', [SlackIntegrationController::class, 'disconnect'])->name('slack.disconnect');
        Route::post('/slack/tests', [SlackIntegrationController::class, 'test'])->middleware('throttle:5,1')->name('slack.test');
        Route::get('/', [IntegrationsController::class, 'index'])->name('index');
        Route::post('/', [IntegrationsController::class, 'storeIntegration'])->name('store');
        Route::post('/sync-events', [IntegrationsController::class, 'storeSyncEvent'])->name('sync-events.store');
        Route::post('/outbox', [IntegrationsController::class, 'storeOutbox'])->name('outbox.store');
        Route::post('/channels/{provider}/toggle', [IntegrationsController::class, 'toggleChannel'])->whereAlpha('provider')->name('channels.toggle');
        Route::post('/channels/{provider}/test', [IntegrationsController::class, 'testChannel'])->whereAlpha('provider')->middleware('throttle:30,1')->name('channels.test');
        Route::post('/external-tasks', [IntegrationsController::class, 'linkTask'])->name('external-tasks.store');
    });
