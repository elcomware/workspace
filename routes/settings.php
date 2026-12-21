<?php

use App\Http\Controllers\Settings\AvatarController;
use App\Http\Controllers\Settings\PreferencesController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\SessionsController;
/* @chisel-password-confirmation */
use Illuminate\Auth\Middleware\RequirePassword;
/* @end-chisel-password-confirmation */
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');
    Route::get('settings/avatar/{member}/{version}', [AvatarController::class, 'member'])->whereNumber('member')->name('member.avatar');
    Route::get('settings/avatar', [AvatarController::class, 'show'])->name('avatar.show');
    Route::post('settings/avatar', [AvatarController::class, 'store'])->middleware('throttle:10,1')->name('avatar.store');
    Route::delete('settings/avatar', [AvatarController::class, 'destroy'])->name('avatar.destroy');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        /* @chisel-password-confirmation */
        ->middleware(RequirePassword::class)
        /* @end-chisel-password-confirmation */
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::patch('settings/language', [PreferencesController::class, 'updateLanguage'])->name('language.update');

    Route::get('settings/appearance', [PreferencesController::class, 'edit'])->name('appearance.edit');
    Route::patch('settings/appearance', [PreferencesController::class, 'update'])->name('appearance.update');

    Route::get('settings/sessions', [SessionsController::class, 'index'])->name('sessions.index');
    Route::delete('settings/sessions/others', [SessionsController::class, 'destroyOthers'])->name('sessions.destroy-others');
    Route::delete('settings/sessions/{sessionId}', [SessionsController::class, 'destroy'])->name('sessions.destroy');
});

/* @chisel-passkeys */
Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
/* @end-chisel-passkeys */
