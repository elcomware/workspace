<?php

use Illuminate\Support\Facades\Route;
use Modules\Access\Http\Controllers\ApprovalController;
use Modules\Access\Http\Controllers\EntityAccountingCalendarController;
use Modules\Access\Http\Controllers\IndividualGrantController;
use Modules\Access\Http\Controllers\InvitationController;
use Modules\Access\Http\Controllers\InvitationRedemptionController;
use Modules\Access\Http\Controllers\LegalEntityController;
use Modules\Access\Http\Controllers\LocationController;
use Modules\Access\Http\Controllers\MemberController;
use Modules\Access\Http\Controllers\NumberingController;
use Modules\Access\Http\Controllers\OrganizationCalendarsController;
use Modules\Access\Http\Controllers\OrganizationContactController;
use Modules\Access\Http\Controllers\OrganizationController;
use Modules\Access\Http\Controllers\RoleController;
use Modules\Access\Http\Controllers\TeamController;
use Modules\Access\Http\Controllers\UnitActionController;
use Modules\Access\Http\Controllers\UnitController;
use Modules\Access\Http\Middleware\PrivateInvitationResponse;

Route::middleware([PrivateInvitationResponse::class, 'auth', 'verified'])->group(function (): void {
    Route::get('/invitations/{token}', [InvitationRedemptionController::class, 'show'])
        ->where('token', '[A-Za-z0-9]+')
        ->name('access.invitations.show');
    Route::post('/invitations/{token}/accept', [InvitationRedemptionController::class, 'accept'])
        ->where('token', '[A-Za-z0-9]+')
        ->middleware('throttle:20,1')
        ->name('access.invitations.accept');
});

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/work', [OrganizationController::class, 'index'])->name('access.organizations.index');
    Route::post('/work/organizations', [OrganizationController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('access.organizations.store');

    Route::middleware(['org.member'])
        ->prefix('/work/{organization:slug}/access')
        ->name('access.')
        ->group(function (): void {
            Route::get('/', [OrganizationController::class, 'show'])->name('index');
            Route::get('/grants', [IndividualGrantController::class, 'index'])->name('grants.index');
            Route::get('/grants/choices', [IndividualGrantController::class, 'choices'])->middleware('throttle:60,1')->name('grants.choices');
            Route::post('/grants', [IndividualGrantController::class, 'store'])->name('grants.store');
            Route::post('/grants/{grant}/revoke', [IndividualGrantController::class, 'revoke'])->whereNumber('grant')->name('grants.revoke');

            Route::post('/locations', [LocationController::class, 'store'])->name('locations.store');

            Route::get('/entities', [LegalEntityController::class, 'index'])->name('entities.index');
            Route::post('/entities', [LegalEntityController::class, 'store'])->name('entities.store');
            Route::patch('/entities/{legalEntity}', [LegalEntityController::class, 'update'])->whereNumber('legalEntity')->name('entities.update');
            Route::post('/entities/{legalEntity}/archive', [LegalEntityController::class, 'archive'])->whereNumber('legalEntity')->name('entities.archive');
            Route::post('/entities/{legalEntity}/primary', [LegalEntityController::class, 'primary'])->whereNumber('legalEntity')->name('entities.primary');

            Route::get('/numbering', [NumberingController::class, 'index'])->name('numbering.index');
            Route::put('/numbering/{documentType}', [NumberingController::class, 'update'])->where('documentType', '[a-z_]+')->name('numbering.update');
            Route::delete('/numbering/{documentType}', [NumberingController::class, 'restore'])->where('documentType', '[a-z_]+')->name('numbering.restore');

            Route::post('/units', [UnitController::class, 'store'])->name('units.store');
            Route::patch('/units/{unit}', [UnitController::class, 'update'])->whereNumber('unit')->name('units.update');

            Route::post('/teams', [TeamController::class, 'store'])->name('teams.store');
            Route::post('/teams/{team}/members', [TeamController::class, 'assignMember'])->whereNumber('team')->name('teams.members.store');

            Route::get('/staff-invitations/choices', [InvitationController::class, 'choices'])->middleware('throttle:60,1')->name('staff-invitations.choices');
            Route::get('/staff-invitations', [InvitationController::class, 'index'])->name('staff-invitations.index');
            Route::delete('/staff-invitations/{invitation}', [InvitationController::class, 'revoke'])->whereNumber('invitation')->name('staff-invitations.revoke');
            Route::post('/staff-accounts/{member}/password-reset', [MemberController::class, 'passwordReset'])->whereNumber('member')->middleware('throttle:5,1')->name('staff-accounts.password-reset');
            Route::get('/staff-accounts/{member}/history', [MemberController::class, 'history'])->whereNumber('member')->middleware('throttle:60,1')->name('staff-accounts.history');
            Route::get('/staff-accounts', [MemberController::class, 'index'])->name('staff-accounts.index');
            Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
            Route::get('/roles/{role}/history', [RoleController::class, 'roleHistory'])->whereNumber('role')->middleware('throttle:60,1')->name('roles.history');
            Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
            Route::put('/roles/{role}/canonical-permissions', [RoleController::class, 'updateCanonicalPermissions'])->whereNumber('role')->name('roles.canonical-permissions.update');
            Route::put('/roles/{role}/permissions', [RoleController::class, 'syncPermissions'])->whereNumber('role')->name('roles.permissions.sync');

            Route::get('/role-assignments/choices', [RoleController::class, 'assignmentChoices'])->middleware('throttle:60,1')->name('assignments.choices');
            Route::get('/role-assignments', [RoleController::class, 'assignments'])->name('assignments.index');
            Route::get('/role-assignments/{assignment}/history', [RoleController::class, 'assignmentHistory'])->whereNumber('assignment')->middleware('throttle:60,1')->name('assignments.history');
            Route::post('/role-assignments', [RoleController::class, 'assign'])->name('assignments.store');
            Route::delete('/role-assignments/{assignment}', [RoleController::class, 'revoke'])->whereNumber('assignment')->name('assignments.destroy');

            Route::post('/invitations', [InvitationController::class, 'store'])->middleware('throttle:10,1')->name('invitations.store');

            Route::patch('/members/{membership}/status', [MemberController::class, 'updateStatus'])->whereNumber('membership')->name('members.status.update');
            Route::put('/members/{membership}/role', [MemberController::class, 'updateRole'])->whereNumber('membership')->name('members.role.update');
            Route::get('/calendars', [OrganizationCalendarsController::class, 'index'])->name('calendars.index');
            Route::post('/calendars', [OrganizationCalendarsController::class, 'store'])->name('calendars.store');
            Route::get('/calendars/entities/{entity}', [EntityAccountingCalendarController::class, 'show'])->whereNumber('entity')->name('calendars.entities.show');
            Route::get('/calendars/entities/{entity}/history', [EntityAccountingCalendarController::class, 'history'])->whereNumber('entity')->name('calendars.entities.history');
            Route::post('/calendars/entities/{entity}/confirm', [EntityAccountingCalendarController::class, 'confirm'])->whereNumber('entity')->name('calendars.entities.confirm');
            Route::put('/contact', [OrganizationContactController::class, 'update'])->name('contact.update');

            Route::post('/unit-actions', [UnitActionController::class, 'store'])->name('unit-actions.store');
            Route::put('/unit-actions/{unitAction}', [UnitActionController::class, 'update'])->whereNumber('unitAction')->name('unit-actions.update');
            Route::post('/unit-actions/{unitAction}/status', [UnitActionController::class, 'advance'])->whereNumber('unitAction')->name('unit-actions.advance');
            Route::patch('/profile', [MemberController::class, 'updateProfile'])->name('profile.update');

            Route::post('/approvals', [ApprovalController::class, 'store'])->name('approvals.store');
            Route::post('/approvals/{approvalRequest}/steps/{step}/decide', [ApprovalController::class, 'decide'])
                ->whereNumber(['approvalRequest', 'step'])
                ->name('approvals.steps.decide');
        });
});
