<?php

use Illuminate\Support\Facades\Route;
use Modules\Support\Http\Controllers\SupportController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/support')
    ->name('support.')
    ->group(function (): void {
        Route::get('/', [SupportController::class, 'index'])->name('index');
        Route::post('/threads', [SupportController::class, 'storeThread'])->name('threads.store');
        Route::post('/threads/{thread}/messages', [SupportController::class, 'storeMessage'])->whereNumber('thread')->name('messages.store');
        Route::post('/tickets', [SupportController::class, 'storeTicket'])->name('tickets.store');
        Route::post('/tickets/{ticket}/status', [SupportController::class, 'updateTicketStatus'])->whereNumber('ticket')->name('tickets.status');
        Route::post('/tickets/{ticket}/read', [SupportController::class, 'read'])->whereNumber('ticket')->name('tickets.read');
        Route::post('/tickets/{ticket}/assign', [SupportController::class, 'assignTicket'])->whereNumber('ticket')->name('tickets.assign');
        Route::get('/tickets/{ticket}/reply-history', [SupportController::class, 'replyHistory'])->whereNumber('ticket')->name('tickets.reply-history');
        Route::post('/tickets/{ticket}/replies', [SupportController::class, 'replyToTicket'])->whereNumber('ticket')->name('tickets.replies.store');
    });
