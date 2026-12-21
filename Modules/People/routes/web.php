<?php

use Illuminate\Support\Facades\Route;
use Modules\People\Http\Controllers\PeopleController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/people')
    ->name('people.')
    ->group(function (): void {
        Route::get('/', [PeopleController::class, 'index'])->name('index');
        Route::post('/positions', [PeopleController::class, 'storePosition'])->name('positions.store');
        Route::post('/vacancies', [PeopleController::class, 'storeVacancy'])->name('vacancies.store');
        Route::post('/vacancies/{vacancy}/applications', [PeopleController::class, 'storeApplication'])->whereNumber('vacancy')->name('applications.store');
        Route::post('/employees/{employee}/manager', [PeopleController::class, 'updateManager'])->whereNumber('employee')->name('employees.manager');
        Route::post('/leave', [PeopleController::class, 'storeLeave'])->name('leave.store');
        Route::post('/employees/{employee}/assignment', [PeopleController::class, 'updateAssignment'])->whereNumber('employee')->name('employees.assignment');
        Route::post('/roles', [PeopleController::class, 'storeRole'])->name('roles.store');
        Route::post('/roles/{vacancy}', [PeopleController::class, 'updateRole'])->whereNumber('vacancy')->name('roles.update');
        Route::post('/roles-status', [PeopleController::class, 'roleStatus'])->name('roles.status');
        Route::post('/applications/{application}/interviews', [PeopleController::class, 'storeInterview'])->whereNumber('application')->name('applications.interviews.store');
        Route::post('/applications/{application}/decision', [PeopleController::class, 'decide'])->whereNumber('application')->name('applications.decision');
        Route::post('/applications/{application}/hire', [PeopleController::class, 'hire'])->whereNumber('application')->name('applications.hire');
        Route::post('/onboarding', [PeopleController::class, 'startOnboarding'])->name('onboarding.store');
        Route::post('/onboarding/{plan}', [PeopleController::class, 'updateOnboarding'])->whereNumber('plan')->name('onboarding.update');
        Route::post('/onboarding/{plan}/tasks', [PeopleController::class, 'storeMilestone'])->whereNumber('plan')->name('onboarding.tasks.store');
        Route::post('/onboarding/{plan}/tasks/{task}', [PeopleController::class, 'updateMilestone'])->whereNumber(['plan', 'task'])->name('onboarding.tasks.update');
        Route::post('/leave/{leave}/decision', [PeopleController::class, 'decideLeave'])->whereNumber('leave')->name('leave.decision');
        Route::post('/tasks/{task}/assignee', [PeopleController::class, 'assignTask'])->whereNumber('task')->name('tasks.assign');
    });
