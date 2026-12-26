<?php

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Access\Models\Unit;

it('resolves canonical grants using tenant, membership, exact action and assignment scope', function () {
    $owner = User::factory()->create();
    $reader = User::factory()->create();
    $other = User::factory()->create();
    $bootstrap = app(BootstrapOrganization::class);
    $organization = $bootstrap->handle($owner, 'Permission test', 'permission-test', 'XOF');
    $foreign = $bootstrap->handle($other, 'Other scope', 'other-scope', 'XOF');
    $ownerMember = Membership::query()->where('organization_id', $organization->id)->where('user_id', $owner->id)->sole();
    $member = Membership::create(['organization_id' => $organization->id, 'user_id' => $reader->id, 'status' => 'active']);
    $role = Role::create(['organization_id' => $organization->id, 'code' => 'resource_limited', 'title' => 'Resource limited']);
    $unit = Unit::create(['organization_id' => $organization->id, 'code' => 'ONE', 'name' => 'One']);
    $otherUnit = Unit::create(['organization_id' => $organization->id, 'code' => 'TWO', 'name' => 'Two']);
    $view = Permission::query()->where('organization_id', $organization->id)->where('code', 'access.roles.view')->sole();
    $wildcard = Permission::query()->where('organization_id', $organization->id)->where('code', 'access.role_assignments.*')->sole();
    $role->permissions()->attach([$view->id => ['organization_id' => $organization->id], $wildcard->id => ['organization_id' => $organization->id]]);
    $assignment = app(GrantRoleAssignment::class)->handle($organization, $ownerMember, ['member_id' => $member->id, 'role_id' => $role->id, 'unit_id' => $unit->id, 'starts' => now()->subDay()->toIso8601String()]);
    $access = app(AccessControl::class);
    expect($access->hasPermission($owner, $organization, 'access.roles.create'))->toBeTrue()
        ->and($access->hasPermission($owner, $organization, 'access.role_assignments.revoke'))->toBeTrue()
        ->and($access->hasPermission($reader, $organization, 'access.roles.view', $unit->id))->toBeTrue()
        ->and($access->hasPermission($reader, $organization, 'access.roles.create', $unit->id))->toBeFalse()
        ->and($access->hasPermission($reader, $organization, 'access.role_assignments.revoke', $unit->id))->toBeTrue()
        ->and($access->hasPermission($reader, $organization, 'access.roles.view', $otherUnit->id))->toBeFalse()
        ->and($access->hasPermission($reader, $organization, 'access.roles.view'))->toBeFalse()
        ->and($access->hasPermission($reader, $foreign, 'access.roles.view', $unit->id))->toBeFalse()
        ->and($access->hasPermission($owner, $organization, 'access.unregistered.view'))->toBeFalse();
    expect(fn () => DB::transaction(fn () => $access->lockGlobalPermission($organization, $member, 'access.roles.view')))->toThrow(AuthorizationException::class);
    $assignment->update(['unit_id' => null]);
    expect(DB::transaction(fn () => $access->lockGlobalPermission($organization, $member, 'access.role_assignments.revoke'))->id)->toBe($member->id);
    $assignment->update(['ends' => now()]);
    expect($access->hasPermission($reader, $organization, 'access.roles.view'))->toBeFalse();
    expect(fn () => DB::transaction(fn () => $access->lockGlobalPermission($organization, $member, 'access.role_assignments.revoke')))->toThrow(AuthorizationException::class);
});

it('backfills only concrete operations for historical role administrators and keeps their scope', function () {
    $owner = User::factory()->create();
    $organization = app(BootstrapOrganization::class)->handle($owner, 'Historical roles', 'historical-roles', 'XOF');
    $legacy = Role::create(['organization_id' => $organization->id, 'code' => 'historical_admin', 'title' => 'Historical admin']);
    $unrelated = Role::create(['organization_id' => $organization->id, 'code' => 'unrelated', 'title' => 'Unrelated']);
    $old = Permission::query()->where('organization_id', $organization->id)->where('code', 'roles.manage')->sole();
    $legacy->permissions()->attach([$old->id => ['organization_id' => $organization->id]]);
    $before = DB::table('role_assignments')->count();
    $migration = require base_path('Modules/Access/database/migrations/2026_12_28_000005_register_access_resource_permissions.php');
    $migration->up();
    $migration->up();
    $codes = $legacy->permissions()->pluck('permissions.code')->sort()->values()->all();
    expect($codes)->toBe(['access.role_assignments.create', 'access.role_assignments.revoke', 'access.role_assignments.view', 'access.roles.create', 'access.roles.update', 'access.roles.view', 'roles.manage'])
        ->and($unrelated->permissions()->count())->toBe(0)
        ->and(DB::table('role_assignments')->count())->toBe($before);
});
