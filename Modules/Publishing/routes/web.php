<?php

use Illuminate\Support\Facades\Route;
use Modules\Publishing\Http\Controllers\CmsEntryController;
use Modules\Publishing\Http\Controllers\LocaleBuilderController;
use Modules\Publishing\Http\Controllers\MenuBuilderController;
use Modules\Publishing\Http\Controllers\PageBuilderController;
use Modules\Publishing\Http\Controllers\PublicSiteController;
use Modules\Publishing\Http\Controllers\PublishingController;

// Public published pages (drafts and disabled locales always return 404)
Route::get('/site/{organization:slug}/{localeTag}/{path?}', [PublicSiteController::class, 'show'])
    ->where('path', '.*')
    ->name('publishing.public.show');

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/publishing')
    ->name('publishing.')
    ->group(function (): void {
        Route::get('/', [PublishingController::class, 'index'])->name('index');

        Route::post('/locales', [PublishingController::class, 'storeLocale'])->name('locales.store');
        Route::post('/sites', [PublishingController::class, 'storeSite'])->name('sites.store');
        Route::post('/sites/{site}/locales', [PublishingController::class, 'toggleSiteLocale'])->whereNumber('site')->name('site-locales.toggle');

        Route::post('/pages', [PublishingController::class, 'storePage'])->name('pages.store');
        Route::post('/routes/{pageRoute}/versions', [PublishingController::class, 'storeVersion'])->whereNumber('pageRoute')->name('versions.store');
        Route::post('/versions/{pageVersion}/publish', [PublishingController::class, 'publishVersion'])->whereNumber('pageVersion')->name('versions.publish');

        Route::post('/menus', [PublishingController::class, 'storeMenu'])->name('menus.store');
        Route::post('/menus/{menu}/items', [PublishingController::class, 'storeMenuItem'])->whereNumber('menu')->name('menu-items.store');

        Route::post('/versions/{pageVersion}/questionnaires', [PublishingController::class, 'storeQuestionnaire'])->whereNumber('pageVersion')->name('questionnaires.store');
        Route::post('/questionnaires/{questionnaire}/questions', [PublishingController::class, 'storeQuestion'])->whereNumber('questionnaire')->name('questions.store');

        // Website CMS screen (default view)
        Route::post('/entries', [CmsEntryController::class, 'store'])->name('entries.store');
        Route::put('/entries/{page}', [CmsEntryController::class, 'update'])->whereNumber('page')->name('entries.update');

        // Page builder screen (?view=pages)
        Route::post('/page-builder/pages', [PageBuilderController::class, 'store'])->name('page-builder.store');
        Route::post('/page-builder/pages/{page}/draft', [PageBuilderController::class, 'saveDraft'])->whereNumber('page')->name('page-builder.draft');
        Route::post('/page-builder/pages/{page}/publish', [PageBuilderController::class, 'publish'])->whereNumber('page')->name('page-builder.publish');
        Route::post('/page-builder/pages/{page}/unpublish', [PageBuilderController::class, 'unpublish'])->whereNumber('page')->name('page-builder.unpublish');
        Route::get('/page-builder/pages/{page}/preview', [PageBuilderController::class, 'preview'])->whereNumber('page')->name('page-builder.preview');

        // Menu builder screen (?view=menus)
        Route::post('/menu-builder/draft', [MenuBuilderController::class, 'saveDraft'])->name('menu-builder.draft');
        Route::post('/menu-builder/publish', [MenuBuilderController::class, 'publish'])->name('menu-builder.publish');

        // Locale builder screen (?view=locales)
        Route::post('/locale-builder/draft', [LocaleBuilderController::class, 'saveDraft'])->name('locale-builder.draft');
        Route::post('/locale-builder/publish', [LocaleBuilderController::class, 'publish'])->name('locale-builder.publish');
    });
