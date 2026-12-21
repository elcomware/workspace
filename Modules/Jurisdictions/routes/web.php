<?php

use Illuminate\Support\Facades\Route;
use Modules\Jurisdictions\Http\Controllers\JurisdictionController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/jurisdictions')
    ->name('jurisdictions.')
    ->group(function (): void {
        Route::get('/', [JurisdictionController::class, 'index'])->name('index');
        Route::post('/{code}/verify', [JurisdictionController::class, 'verify'])
            ->where('code', '[A-Za-z0-9-]+')
            ->name('verify');
    });
