<?php

use Illuminate\Support\Facades\Route;
use Modules\Catalogue\Http\Controllers\CatalogueController;
use Modules\Catalogue\Http\Controllers\OfferEntryController;
use Modules\Catalogue\Http\Controllers\PurchasePolicyController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/catalogue')
    ->name('catalogue.')
    ->group(function (): void {
        Route::get('/', [CatalogueController::class, 'index'])->name('index');
        Route::post('/groups', [CatalogueController::class, 'storeGroup'])->name('groups.store');
        Route::post('/offers', [CatalogueController::class, 'storeOffer'])->name('offers.store');
        Route::patch('/offers/{offer}/toggle', [CatalogueController::class, 'toggleOffer'])->whereNumber('offer')->name('offers.toggle');
        Route::post('/offers/{offer}/prices', [CatalogueController::class, 'storePrice'])->whereNumber('offer')->name('prices.store');
        // Offers & pricing editor (bilingual draft → publish)
        Route::post('/entries', [OfferEntryController::class, 'store'])->name('entries.store');
        Route::put('/entries/{offer}', [OfferEntryController::class, 'update'])->whereNumber('offer')->name('entries.update');
        Route::get('/offers/{offer}/purchase-policy', [PurchasePolicyController::class, 'show'])->whereNumber('offer')->name('purchase-policy.show');
        Route::get('/offers/{offer}/purchase-policy/releases', [PurchasePolicyController::class, 'releaseOptions'])->whereNumber('offer')->name('purchase-policy.releases');
        Route::post('/offers/{offer}/purchase-policy', [PurchasePolicyController::class, 'store'])->whereNumber('offer')->name('purchase-policy.store');
        Route::post('/offers/{offer}/purchase-policy/approve', [PurchasePolicyController::class, 'publish'])->whereNumber('offer')->name('purchase-policy.approve');
        Route::post('/offers/{offer}/outputs', [CatalogueController::class, 'storeOutput'])->whereNumber('offer')->name('outputs.store');
    });
