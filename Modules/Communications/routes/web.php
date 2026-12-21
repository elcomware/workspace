<?php

use Illuminate\Support\Facades\Route;
use Modules\Communications\Http\Controllers\CommunicationsController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/communications')
    ->name('communications.')
    ->group(function (): void {
        Route::get('/', [CommunicationsController::class, 'index'])->name('index');
        Route::post('/conversations/bulk-read', [CommunicationsController::class, 'bulkMarkRead'])->name('conversations.bulk-read');
        Route::post('/conversations/{conversation}/messages', [CommunicationsController::class, 'reply'])->whereNumber('conversation')->middleware('throttle:60,1')->name('conversations.messages.store');
        Route::post('/conversations/{conversation}/read', [CommunicationsController::class, 'markConversationRead'])->whereNumber('conversation')->name('conversations.read');
        Route::post('/mail', [CommunicationsController::class, 'queueMail'])->name('mail.store');
        Route::post('/mail/{mailQueueItem}/sent', [CommunicationsController::class, 'markSent'])->whereNumber('mailQueueItem')->name('mail.sent');
        Route::post('/notifications', [CommunicationsController::class, 'storeNotification'])->name('notifications.store');
        Route::post('/notifications/{notification}/read', [CommunicationsController::class, 'readNotification'])->whereNumber('notification')->name('notifications.read');
    });
