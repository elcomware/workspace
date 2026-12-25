<?php

use Illuminate\Support\Facades\Route;
use Modules\Learning\Http\Controllers\CurriculumController;
use Modules\Learning\Http\Controllers\OfferingController;

Route::middleware(['auth', 'verified', 'org.member'])->prefix('/work/{organization:slug}/learning')->name('learning.')->group(function (): void {
    Route::get('/', [CurriculumController::class, 'index'])->name('index');
    Route::get('/offerings', [OfferingController::class, 'index'])->name('offerings.index');
    Route::post('/offerings', [OfferingController::class, 'store'])->name('offerings.store');
    Route::post('/offerings/{offering}/open', [OfferingController::class, 'open'])->whereNumber('offering')->name('offerings.open');
    Route::post('/offerings/{offering}/close', [OfferingController::class, 'close'])->whereNumber('offering')->name('offerings.close');
    Route::post('/offerings/registrations/{registration}/decision', [OfferingController::class, 'decide'])->whereNumber('registration')->name('offerings.decide');
    Route::post('/offerings/grants/{grant}/change', [OfferingController::class, 'changeGrant'])->whereNumber('grant')->name('offerings.change');
    Route::get('/curriculum', [CurriculumController::class, 'curriculum'])->name('curriculum');
    Route::post('/media/prepare', [CurriculumController::class, 'prepareMedia'])->name('media.prepare');
    Route::post('/nodes', [CurriculumController::class, 'store'])->name('nodes.store');
    Route::put('/nodes/{node}/translation', [CurriculumController::class, 'save'])->whereNumber('node')->name('nodes.save');
    Route::post('/nodes/{node}/review', [CurriculumController::class, 'review'])->whereNumber('node')->name('nodes.review');
    Route::post('/releases/{root}', [CurriculumController::class, 'release'])->whereNumber('root')->name('release');
});
