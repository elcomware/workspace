<?php

use Illuminate\Support\Facades\Route;
use Modules\Learning\Http\Controllers\CurriculumController;

Route::middleware(['auth', 'verified', 'org.member'])->prefix('/work/{organization:slug}/learning')->name('learning.')->group(function (): void {
    Route::get('/', [CurriculumController::class, 'index'])->name('index');
    Route::get('/curriculum', [CurriculumController::class, 'curriculum'])->name('curriculum');
    Route::post('/media/prepare', [CurriculumController::class, 'prepareMedia'])->name('media.prepare');
    Route::post('/nodes', [CurriculumController::class, 'store'])->name('nodes.store');
    Route::put('/nodes/{node}/translation', [CurriculumController::class, 'save'])->whereNumber('node')->name('nodes.save');
    Route::post('/nodes/{node}/review', [CurriculumController::class, 'review'])->whereNumber('node')->name('nodes.review');
    Route::post('/releases/{root}', [CurriculumController::class, 'release'])->whereNumber('root')->name('release');
});
