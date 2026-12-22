<?php

use Illuminate\Support\Facades\Route;
use Modules\Marketing\Http\Controllers\MarketingController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/marketing')
    ->name('marketing.')
    ->group(function (): void {
        Route::get('/', [MarketingController::class, 'index'])->name('index');
        Route::post('/campaigns', [MarketingController::class, 'storeCampaign'])->name('campaigns.store');
        Route::post('/campaigns/ready', [MarketingController::class, 'markReady'])->name('campaigns.ready');
        Route::post('/campaigns/{campaign}', [MarketingController::class, 'updateCampaign'])
            ->whereNumber('campaign')
            ->name('campaigns.update');
        Route::post('/campaigns/{campaign}/draft', [MarketingController::class, 'draft'])
            ->whereNumber('campaign')
            ->name('campaigns.draft');
        Route::post('/campaigns/{campaign}/enquiry-link', [MarketingController::class, 'enquiryLink'])
            ->whereNumber('campaign')
            ->name('campaigns.enquiry-link');
        Route::post('/campaigns/{campaign}/status', [MarketingController::class, 'campaignStatus'])
            ->whereNumber('campaign')
            ->name('campaigns.status');
    });
