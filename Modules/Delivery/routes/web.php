<?php

use Illuminate\Support\Facades\Route;
use Modules\Delivery\Http\Controllers\DeliveryBoardController;
use Modules\Delivery\Http\Controllers\DeliveryController;
use Modules\Delivery\Http\Controllers\MyWorkCalendarController;
use Modules\Delivery\Http\Controllers\PersonalTodoController;
use Modules\Delivery\Http\Controllers\PortfolioRecordSearchController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/delivery')
    ->name('delivery.')
    ->group(function (): void {
        Route::get('/', [DeliveryController::class, 'index'])->name('index');
        Route::get('/record-finder', PortfolioRecordSearchController::class)->middleware('throttle:60,1,delivery-record-finder')->name('record-finder');
        Route::post('/projects', [DeliveryController::class, 'storeProject'])->name('projects.store');
        Route::post('/desk/projects', [DeliveryBoardController::class, 'storeProject'])->name('desk.projects.store');
        Route::post('/desk/leads', [DeliveryBoardController::class, 'assignLeads'])->name('desk.leads');
        Route::post('/desk/projects/{project}', [DeliveryBoardController::class, 'updateProject'])->whereNumber('project')->name('desk.projects.update');
        Route::post('/desk/projects/{project}/client-access', [DeliveryBoardController::class, 'clientAccess'])->whereNumber('project')->name('desk.projects.client-access');
        Route::post('/desk/projects/{project}/tasks', [DeliveryBoardController::class, 'storeTask'])->whereNumber('project')->name('desk.tasks.store');
        Route::post('/desk/projects/{project}/sprint', [DeliveryBoardController::class, 'planSprint'])->whereNumber('project')->name('desk.sprint');
        Route::post('/desk/projects/{project}/versions', [DeliveryBoardController::class, 'storeVersion'])->whereNumber('project')->name('desk.versions.store');
        Route::post('/desk/tasks/{task}', [DeliveryBoardController::class, 'updateTask'])->whereNumber('task')->name('desk.tasks.update');
        Route::post('/desk/versions/{version}/share', [DeliveryBoardController::class, 'shareVersion'])->whereNumber('version')->name('desk.versions.share');
        Route::post('/desk/versions/{version}/comments', [DeliveryBoardController::class, 'commentVersion'])->whereNumber('version')->name('desk.versions.comments');
        Route::post('/projects/{project}/baselines', [DeliveryController::class, 'storeBaseline'])->whereNumber('project')->name('baselines.store');
        Route::post('/baselines/{baseline}/forecasts', [DeliveryController::class, 'storeForecast'])->whereNumber('baseline')->name('forecasts.store');
        Route::post('/control-reviews', [DeliveryController::class, 'upsertControlReview'])->name('control-reviews.upsert');
        Route::post('/projects/{project}/tasks', [DeliveryController::class, 'storeTask'])->whereNumber('project')->name('tasks.store');
        Route::post('/tasks/{task}/move', [DeliveryController::class, 'moveTask'])->whereNumber('task')->name('tasks.move');
        Route::post('/tasks/{task}/dependencies', [DeliveryController::class, 'addDependency'])->whereNumber('task')->name('tasks.dependencies.store');
        Route::post('/tasks/{task}/time', [DeliveryController::class, 'storeTimeEntry'])->whereNumber('task')->name('tasks.time.store');
        Route::post('/projects/{project}/risks', [DeliveryController::class, 'storeRisk'])->whereNumber('project')->name('risks.store');
        Route::post('/projects/{project}/change-requests', [DeliveryController::class, 'storeChangeRequest'])->whereNumber('project')->name('change-requests.store');
        Route::post('/projects/{project}/deliverables', [DeliveryController::class, 'storeDeliverable'])->whereNumber('project')->name('deliverables.store');
        Route::post('/deliverables/{deliverable}/versions', [DeliveryController::class, 'publishVersion'])->whereNumber('deliverable')->name('deliverables.versions.store');
    });

require __DIR__.'/control.php';
require __DIR__.'/gates.php';
require __DIR__.'/work.php';
require __DIR__.'/registers.php';

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/delivery/personal-todos')
    ->name('delivery.personal-todos.')
    ->group(function (): void {
        Route::post('/', [PersonalTodoController::class, 'store'])->name('store');
        Route::get('/choices', [PersonalTodoController::class, 'choices'])->name('choices');
        Route::get('/{id}', [PersonalTodoController::class, 'show'])->where('id', '[1-9][0-9]{0,17}')->name('show');
        Route::patch('/{id}', [PersonalTodoController::class, 'update'])->where('id', '[1-9][0-9]{0,17}')->name('update');
        Route::patch('/{id}/status', [PersonalTodoController::class, 'status'])->where('id', '[1-9][0-9]{0,17}')->name('status');
    });

Route::middleware(['auth', 'verified', 'org.member'])
    ->get('/work/{organization:slug}/my-work/calendar', MyWorkCalendarController::class)
    ->name('delivery.my-work.calendar');
