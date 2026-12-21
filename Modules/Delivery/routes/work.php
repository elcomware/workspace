<?php

use Illuminate\Support\Facades\Route;
use Modules\Delivery\Http\Controllers\WorkController;

Route::middleware(['auth', 'verified', 'org.member'])->post('/work/{organization:slug}/delivery/work/{project}', WorkController::class)->whereNumber('project')->name('delivery.work');
