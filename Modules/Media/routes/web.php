<?php

use Illuminate\Support\Facades\Route;
use Modules\Media\Http\Controllers\LibraryController;
use Modules\Media\Http\Controllers\MediaApiController;
use Modules\Media\Http\Controllers\MediaDeliveryController;
use Modules\Media\Http\Controllers\SlotController;
use Modules\Media\Http\Controllers\SlotDeliveryController;
use Modules\Media\Http\Controllers\SpaceController;
use Modules\Media\Http\Controllers\UploadController;

// Public: a slot's published file under a stable address, with its real file name.
Route::middleware('web')->get('/media/slot/{key}', SlotDeliveryController::class)->where('key', '[a-z0-9._-]+')->name('media.slot');

Route::middleware(['web', 'auth', 'verified'])->prefix('media')->name('media.')->group(function () {
    Route::get('/spaces/options', [SpaceController::class, 'options'])->name('spaces.options');
    Route::get('/spaces/{library}', [SpaceController::class, 'settings'])->name('spaces.settings');
    Route::post('/spaces', [SpaceController::class, 'save'])->name('spaces.store');
    Route::patch('/spaces/{library}', [SpaceController::class, 'save'])->name('spaces.update');
    Route::post('/spaces/{library}/archive', [SpaceController::class, 'archive'])->name('spaces.archive');
    // Pages
    Route::get('/', [LibraryController::class, 'index'])->name('index');
    Route::get('/{library}/{folder?}', [LibraryController::class, 'show'])->whereNumber(['library', 'folder'])->name('show');

    // JSON APIs for the 3-pane workspace & MediaPicker
    Route::get('/tree', [MediaApiController::class, 'tree'])->name('tree');
    Route::get('/items', [MediaApiController::class, 'items'])->name('items.query');
    Route::get('/items/{item}/inspect', [MediaApiController::class, 'inspect'])->whereNumber('item')->name('items.inspect');
    Route::get('/storage', [MediaApiController::class, 'storage'])->name('storage');

    // Signed private delivery with ETag & private cache headers
    Route::middleware(['signed'])->prefix('signed')->name('signed.')->group(function () {
        Route::get('/items/{item}/rendition/{preset}', [MediaDeliveryController::class, 'rendition'])->whereNumber('item')->name('rendition');
        Route::get('/items/{item}/preview', [MediaDeliveryController::class, 'preview'])->whereNumber('item')->name('preview');
        Route::get('/items/{item}/download', [MediaDeliveryController::class, 'download'])->whereNumber('item')->name('download');
    });

    // Chunked resumable uploads (media_uploads / media_upload_parts)
    Route::post('/{library}/uploads', [UploadController::class, 'init'])->whereNumber('library')->middleware('throttle:60,1')->name('uploads.init');
    Route::post('/uploads/{upload}/parts/{partNumber}', [UploadController::class, 'part'])->whereNumber(['upload', 'partNumber'])->middleware('throttle:240,1')->name('uploads.part');
    Route::post('/uploads/{upload}/complete', [UploadController::class, 'complete'])->whereNumber('upload')->middleware('throttle:60,1')->name('uploads.complete');
    Route::delete('/uploads/{upload}', [UploadController::class, 'cancel'])->whereNumber('upload')->middleware('throttle:60,1')->name('uploads.cancel');

    // Direct upload + legacy/compatible preview & download routes
    Route::post('/{library}/items', [LibraryController::class, 'upload'])->whereNumber('library')->middleware('throttle:30,1')->name('items.store');
    Route::get('/items/{item}/preview', [LibraryController::class, 'preview'])->whereNumber('item')->name('items.preview');
    Route::get('/items/{item}/download', [LibraryController::class, 'download'])->whereNumber('item')->name('items.download');

    // Item actions & bulk ops
    Route::post('/items/bulk-share', [LibraryController::class, 'bulkShare'])->middleware('throttle:60,1')->name('items.bulk-share');
    Route::post('/items/bulk-move', [MediaApiController::class, 'bulkMove'])->middleware('throttle:60,1')->name('items.bulk-move');
    Route::post('/items/bulk-tag', [MediaApiController::class, 'bulkTag'])->middleware('throttle:60,1')->name('items.bulk-tag');
    Route::post('/items/bulk-trash', [MediaApiController::class, 'bulkTrash'])->middleware('throttle:60,1')->name('items.bulk-trash');
    Route::post('/items/{item}/share', [LibraryController::class, 'share'])->whereNumber('item')->middleware('throttle:60,1')->name('items.share');
    Route::post('/items/{item}/publish', [MediaApiController::class, 'publish'])->whereNumber('item')->middleware('throttle:30,1')->name('items.publish');
    Route::post('/items/{item}/slots', [SlotController::class, 'assign'])->whereNumber('item')->middleware('throttle:60,1')->name('items.slots.assign');
    Route::delete('/items/{item}/slots', [SlotController::class, 'release'])->whereNumber('item')->middleware('throttle:60,1')->name('items.slots.release');
    Route::delete('/items/{item}', [LibraryController::class, 'destroy'])->whereNumber('item')->middleware('throttle:30,1')->name('items.destroy');
    Route::post('/trash/restore', [MediaApiController::class, 'restore'])->middleware('throttle:60,1')->name('trash.restore');
    Route::post('/collections', [MediaApiController::class, 'storeCollection'])->middleware('throttle:30,1')->name('collections.store');

    // Folder CRUD & move (cycle-checked)
    Route::post('/{library}/folders', [LibraryController::class, 'store'])->whereNumber('library')->middleware('throttle:30,1')->name('store');
    Route::patch('/{library}/folders/{folder}', [MediaApiController::class, 'renameFolder'])->whereNumber(['library', 'folder'])->middleware('throttle:60,1')->name('folders.update');
    Route::post('/{library}/folders/{folder}/move', [MediaApiController::class, 'moveFolder'])->whereNumber(['library', 'folder'])->middleware('throttle:60,1')->name('folders.move');
    Route::delete('/{library}/folders/{folder}', [MediaApiController::class, 'trashFolder'])->whereNumber(['library', 'folder'])->middleware('throttle:30,1')->name('folders.destroy');
});
