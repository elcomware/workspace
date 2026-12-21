<?php

use Illuminate\Support\Facades\Route;
use Modules\Documents\Http\Controllers\DocumentsController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/documents')
    ->name('documents.')
    ->group(function (): void {
        Route::get('/', [DocumentsController::class, 'index'])->name('index');
        Route::post('/brands', [DocumentsController::class, 'storeBrand'])->name('brands.store');
        Route::post('/templates', [DocumentsController::class, 'storeTemplate'])->name('templates.store');
        Route::post('/', [DocumentsController::class, 'storeDocument'])->name('store');
        Route::post('/{document}/versions', [DocumentsController::class, 'storeVersion'])->whereNumber('document')->name('versions.store');

        // Document studio (v11 office/DocumentStudio.tsx)
        Route::post('/studio/draft', [DocumentsController::class, 'saveDraft'])->name('studio.draft.store');
        Route::put('/studio/draft/{document}', [DocumentsController::class, 'saveDraft'])->whereNumber('document')->name('studio.draft.update');
        Route::post('/studio/archive', [DocumentsController::class, 'archive'])->name('studio.archive');
        Route::post('/studio/letterheads', [DocumentsController::class, 'saveLetterhead'])->name('studio.letterheads.store');
        Route::put('/studio/letterheads/{brand}', [DocumentsController::class, 'saveLetterhead'])->whereNumber('brand')->name('studio.letterheads.update');
        Route::post('/studio/templates', [DocumentsController::class, 'saveStudioTemplate'])->name('studio.templates.store');
    });
