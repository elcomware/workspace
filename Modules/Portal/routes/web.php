<?php

use Illuminate\Support\Facades\Route;
use Modules\Portal\Http\Controllers\PortalController;

// Staff portal access management
Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/portal')
    ->name('portal.staff.')
    ->group(function (): void {
        Route::get('/', [PortalController::class, 'index'])->name('index');
        Route::get('/preview/{project}', [PortalController::class, 'preview'])->whereNumber('project')->name('preview');
        Route::get('/grants/{portalAccess}/avatar/{version}', [PortalController::class, 'avatar'])->name('avatar');
        Route::post('/grants/{portalAccess}', [PortalController::class, 'manage'])->name('manage');
        Route::post('/grants', [PortalController::class, 'storeGrant'])->name('grants.store');
        Route::post('/grants/{portalAccess}/revoke', [PortalController::class, 'revokeGrant'])->whereNumber('portalAccess')->name('grants.revoke');
    });

// External client portal (requires active PortalAccess grant, NOT org membership)
Route::middleware(['auth', 'verified'])
    ->prefix('/portal/{organization:slug}/projects/{project}')
    ->whereNumber('project')
    ->name('portal.client.')
    ->group(function (): void {
        Route::get('/', [PortalController::class, 'showProject'])->name('show');
        Route::post('/updates/{kind}/{id}', [PortalController::class, 'decideUpdate'])->whereIn('kind', ['gate', 'change'])->whereNumber('id')->name('updates');
        Route::get('/versions/{id}/asset', [PortalController::class, 'asset'])->whereNumber('id')->name('asset');
        Route::post('/versions/{deliverableVersion}/decide', [PortalController::class, 'decide'])->whereNumber('deliverableVersion')->name('decide');
        Route::post('/versions/{deliverableVersion}/comments', [PortalController::class, 'storeComment'])->whereNumber('deliverableVersion')->name('comments.store');
        Route::get('/tickets/{ticket}/assets/{asset}', [PortalController::class, 'ticketAsset'])->whereNumber(['ticket', 'asset'])->name('tickets.assets');
        Route::post('/tickets', [PortalController::class, 'storeClientTicket'])->name('tickets.store');
        Route::post('/tickets/{ticket}/replies', [PortalController::class, 'storeTicketReply'])->whereNumber('ticket')->name('tickets.replies.store');
        Route::post('/messages', [PortalController::class, 'storeClientMessage'])->name('messages.store');
    });
