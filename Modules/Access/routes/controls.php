<?php

use Illuminate\Support\Facades\Route;
use Modules\Access\Http\Controllers\ControlsEvidenceController;

Route::get('/work/{organization:slug}/access/controls', ControlsEvidenceController::class)
    ->middleware(['auth', 'verified', 'org.member'])
    ->name('access.controls.index');
