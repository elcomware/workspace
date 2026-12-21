<?php

use Illuminate\Support\Facades\Route;
use Modules\Delivery\Http\Controllers\GateController;

Route::middleware(['auth', 'verified', 'org.member'])->post('/work/{organization:slug}/delivery/projects/{project}/gates', GateController::class)->whereNumber('project')->name('delivery.gates');
Route::middleware(['auth', 'verified', 'org.member'])->post('/work/{organization:slug}/delivery/projects/{project}/deliver', [GateController::class, 'deliver'])->whereNumber('project')->name('delivery.gates.deliver');
