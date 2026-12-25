<?php

use Illuminate\Support\Facades\Route;
use Modules\Sales\Http\Controllers\ClientShortCodeController;
use Modules\Sales\Http\Controllers\ContactDuplicateAdvisoryController;
use Modules\Sales\Http\Controllers\ContactWorkbenchController;
use Modules\Sales\Http\Controllers\FixedRequestOrderController;
use Modules\Sales\Http\Controllers\LeadController;
use Modules\Sales\Http\Controllers\OrdersController;
use Modules\Sales\Http\Controllers\PublicEnquiryController;
use Modules\Sales\Http\Controllers\SalesController;

// Public brief capture (never creates a workspace user or grants org access)
Route::post('/site/{organization:slug}/enquiries', [PublicEnquiryController::class, 'store'])
    ->middleware('throttle:20,1')
    ->name('sales.public.enquiries.store');

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/sales')
    ->name('sales.')
    ->group(function (): void {
        Route::get('/', [SalesController::class, 'index'])->name('index');
        Route::get('/orders', [OrdersController::class, 'index'])->name('orders.index');
        Route::get('/orders/options', [OrdersController::class, 'options'])->middleware('throttle:60,1')->name('orders.options');
        Route::post('/orders/from-fixed-request/{enquiry}', FixedRequestOrderController::class)
            ->whereNumber('enquiry')->name('orders.from-fixed-request');
        Route::post('/orders', [OrdersController::class, 'store'])->name('orders.store');
        Route::patch('/orders/{order}/confirm', [OrdersController::class, 'confirm'])->whereNumber('order')->name('orders.confirm');
        Route::patch('/orders/{order}/accept', [OrdersController::class, 'accept'])->whereNumber('order')->name('orders.accept');
        Route::patch('/orders/{order}/cancel', [OrdersController::class, 'cancel'])->whereNumber('order')->name('orders.cancel');

        Route::get('/directory/accounts', [ContactWorkbenchController::class, 'accounts'])->name('directory.accounts');
        Route::get('/directory/profile/{record}', [ContactWorkbenchController::class, 'profile'])->where('record', '[aceo][0-9]+')->name('directory.profile');
        Route::get('/account-short-codes', [ClientShortCodeController::class, 'index'])->name('accounts.short-codes');
        Route::patch('/accounts/{account}/short-code', [ClientShortCodeController::class, 'update'])->whereNumber('account')->name('accounts.short-code.update');
        Route::post('/accounts', [SalesController::class, 'storeAccount'])->name('accounts.store');
        Route::post('/contacts', [SalesController::class, 'storeContact'])->name('contacts.store');
        Route::post('/duplicate-advisory', ContactDuplicateAdvisoryController::class)->middleware('throttle:40,1')->name('duplicate-advisory');
        Route::post('/enquiries', [SalesController::class, 'storeEnquiry'])->name('enquiries.store');
        Route::post('/enquiries/{enquiry}/convert', [SalesController::class, 'convertEnquiry'])
            ->whereNumber('enquiry')
            ->name('enquiries.convert');

        Route::post('/opportunities/{opportunity}/stage', [SalesController::class, 'moveStage'])
            ->whereNumber('opportunity')
            ->name('opportunities.stage');
        Route::post('/opportunities/{opportunity}/follow-ups', [SalesController::class, 'storeFollowUp'])
            ->whereNumber('opportunity')
            ->name('opportunities.follow-ups.store');
        Route::post('/follow-ups/{followUp}/complete', [SalesController::class, 'completeFollowUp'])
            ->whereNumber('followUp')
            ->name('follow-ups.complete');

        Route::post('/opportunities/{opportunity}/proposals', [SalesController::class, 'storeProposal'])
            ->whereNumber('opportunity')
            ->name('opportunities.proposals.store');
        // Office pipeline: a "lead" is an open enquiry (e12) or an opportunity (o5).
        Route::post('/leads', [LeadController::class, 'storeEnquiry'])->name('leads.store');
        Route::post('/leads/import', [LeadController::class, 'import'])->name('leads.import');
        Route::post('/drafts', [LeadController::class, 'draftDocument'])->name('drafts.store');
        Route::post('/leads/bulk', [LeadController::class, 'bulk'])->name('leads.bulk');
        Route::post('/leads/{lead}/brief', [LeadController::class, 'updateBrief'])->where('lead', '[eo][0-9]+')->name('leads.brief');
        Route::post('/leads/{lead}/stage', [LeadController::class, 'stage'])->where('lead', '[eo][0-9]+')->name('leads.stage');
        Route::post('/leads/{lead}/close', [LeadController::class, 'close'])->where('lead', '[eo][0-9]+')->name('leads.close');
        Route::post('/leads/{lead}/next-step', [LeadController::class, 'nextStep'])->where('lead', '[eo][0-9]+')->name('leads.next-step');
        Route::post('/leads/{lead}/activities', [LeadController::class, 'activity'])->where('lead', '[eo][0-9]+')->name('leads.activities');
        Route::post('/leads/{lead}/proposals', [LeadController::class, 'storeProposal'])->where('lead', '[eo][0-9]+')->name('leads.proposals');
        Route::post('/proposals/{proposal}/share', [LeadController::class, 'shareProposal'])
            ->whereNumber('proposal')
            ->name('proposals.share');
        Route::post('/proposals/{proposal}/decline', [LeadController::class, 'declineProposal'])
            ->whereNumber('proposal')
            ->name('proposals.decline');
        Route::post('/proposals/{proposal}/accept', [SalesController::class, 'acceptProposal'])
            ->whereNumber('proposal')
            ->name('proposals.accept');
    });
