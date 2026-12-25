<?php

use App\Http\Controllers\CredentialVerificationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotebookController;
use App\Http\Controllers\WebsiteController;
use Illuminate\Support\Facades\Route;

// Public website (EN/FR). `/` is the English home page.
Route::get('/sitemap.xml', [WebsiteController::class, 'sitemap'])->name('site.sitemap');
Route::get('/', [WebsiteController::class, 'home'])->name('home');
Route::get('{lang}', [WebsiteController::class, 'home'])->whereIn('lang', ['en', 'fr'])->name('site.home');
Route::post('{lang}/contact', [WebsiteController::class, 'brief'])
    ->whereIn('lang', ['en', 'fr'])
    ->middleware('throttle:public-contact')
    ->name('site.brief');
Route::post('{lang}/offers/{code}/request', [WebsiteController::class, 'submitFixedRequest'])
    ->whereIn('lang', ['en', 'fr'])
    ->where('code', '[a-zA-Z0-9-]{1,48}')
    ->middleware('throttle:public-contact')
    ->name('site.fixed-request');
Route::post('{lang}/careers/apply', [WebsiteController::class, 'apply'])
    ->whereIn('lang', ['en', 'fr'])
    ->middleware('throttle:public-careers')
    ->name('site.apply');
Route::get('/{locale}/verify/certificate/{reference}', CredentialVerificationController::class)->whereIn('locale', ['en', 'fr'])->whereUlid('reference')->middleware('throttle:30,1')->name('learning.certificate.verify');
Route::get('{lang}/{path}', [WebsiteController::class, 'show'])
    ->whereIn('lang', ['en', 'fr'])
    ->where('path', '.*')
    ->name('site.page');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::post('notes', [NotebookController::class, 'store'])->middleware('throttle:30,1')->name('notes.store');
});

require __DIR__.'/settings.php';

Route::get('/portal', [WebsiteController::class, 'portal'])->name('portal.entry');
Route::get('/concepts/{concept?}', fn (?string $concept = null) => redirect('/en/concepts'.($concept ? '/'.$concept : '')))->whereIn('concept', ['studio', 'work', 'institution']);
Route::fallback(fn () => app(WebsiteController::class)->missing());
Route::get('api/public', [WebsiteController::class, 'feed']);
Route::get('api/public/privacy/{lang}', [WebsiteController::class, 'privacySummary'])
    ->whereIn('lang', ['en', 'fr'])
    ->middleware('throttle:60,1')
    ->name('site.privacy-summary');
