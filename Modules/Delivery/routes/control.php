<?php

// Project controls (delivery?view=control) endpoints. Loaded from web.php.

use Illuminate\Support\Facades\Route;
use Modules\Delivery\Http\Controllers\ProjectControlController;

Route::post('/work/{organization:slug}/delivery/projects/{project}/control/{operation}', ProjectControlController::class)
    ->middleware(['auth', 'verified', 'org.member'])->whereNumber('project')->name('delivery.control.write');
