<?php

use Illuminate\Support\Facades\Route;
use Modules\Delivery\Http\Controllers\RegisterController;

Route::post('/work/{organization:slug}/delivery/projects/{project}/records', RegisterController::class)->middleware(['auth', 'verified', 'org.member'])->whereNumber('project')->name('delivery.records');
