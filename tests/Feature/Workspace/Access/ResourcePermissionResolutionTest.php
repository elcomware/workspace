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
use Modules\Access\Services\RolePermissionAuthority;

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

it('registers resource-local manage and wildcard aliases without automatically assigning them', function (): void {
    $owner = User::factory()->create();
    $reader = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Alias fixture', 'alias-fixture');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
    $member = Membership::create(['organization_id' => $org->id, 'user_id' => $reader->id, 'status' => 'active']);
    $aliases = ['access.client_accounts.manage', 'access.client_accounts.*', 'access.client_projects.manage', 'access.client_projects.*', 'access.client_learning.manage', 'access.client_learning.*', 'access.staff_security.manage', 'access.staff_security.*'];
    $permissions = Permission::query()->where('organization_id', $org->id)->whereIn('code', $aliases)->get()->keyBy('code');
    expect($permissions->count())->toBe(count($aliases));
    $access = app(AccessControl::class);
    expect(array_intersect($aliases, $access->effectivePermissionCodes($actor)))->toBe([]);
    $role = Role::create(['organization_id' => $org->id, 'code' => 'learning_alias_reader', 'title' => 'Learning alias reader']);
    $role->permissions()->attach([$permissions['access.client_learning.manage']->id => ['organization_id' => $org->id]]);
    app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $member->id, 'role_id' => $role->id, 'starts' => now()->subDay()->toIso8601String()]);
    expect($access->hasPermission($reader, $org, 'access.client_learning.view'))->toBeTrue()
        ->and($access->hasPermission($reader, $org, 'access.client_learning.suspend'))->toBeFalse()
        ->and($access->hasPermission($reader, $org, 'access.client_projects.view'))->toBeFalse();
    $role->permissions()->attach([$permissions['access.client_learning.*']->id => ['organization_id' => $org->id]]);
    expect($access->hasPermission($reader, $org, 'access.client_learning.resume'))->toBeTrue()
        ->and($access->hasPermission($reader, $org, 'access.client_learning.revoke'))->toBeTrue()
        ->and($access->hasPermission($reader, $org, 'access.staff_security.request_reset'))->toBeFalse();
    $authority = app(RolePermissionAuthority::class);
    expect($authority->canDelegate(['access.client_learning.view'], 'access.client_learning.manage'))->toBeTrue()
        ->and($authority->canDelegate(['access.client_learning.view'], 'access.client_learning.*'))->toBeFalse()
        ->and($authority->canDelegate($access->effectivePermissionCodes($actor), 'access.client_learning.*'))->toBeTrue();
    $migration = require base_path('Modules/Access/database/migrations/2026_12_29_000054_register_remaining_access_aliases.php');
    $before = DB::table('role_permissions')->count();
    $migration->up();
    $migration->up();
    expect(DB::table('role_permissions')->count())->toBe($before);
});

it('projects only concrete resource capabilities and maps existing test roles without wildcard expansion', function (): void {
    $access = app(AccessControl::class);
    expect($access->resourceCapabilities(['sales.orders.manage']))->toBe(['sales.orders.view', 'sales.orders.create'])
        ->and($access->resourceCapabilities(['sales.orders.*']))->toBe(['sales.orders.view', 'sales.orders.create', 'sales.orders.confirm', 'sales.orders.accept', 'sales.orders.cancel', 'sales.orders.export'])
        ->and($access->resourceCapabilities(['access.manage']))->toBe([]);
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Order upgrade', 'order-upgrade');
    $role = Role::create(['organization_id' => $org->id, 'code' => 'prior_sales', 'title' => 'Prior sales']);
    expect(Permission::query()->where('organization_id', $org->id)->where('code', 'sales.manage')->exists())->toBeFalse();
    $old = Permission::query()->create(['organization_id' => $org->id, 'code' => 'sales.manage', 'description' => 'Synthetic removed permission']);
    $role->permissions()->attach([$old->id => ['organization_id' => $org->id]]);
    $migration = require base_path('Modules/Access/database/migrations/2026_12_29_000061_register_sales_order_operations.php');
    $migration->up();
    $before = $role->permissions()->count();
    $migration->up();
    expect($role->permissions()->count())->toBe($before)
        ->and($role->permissions()->pluck('permissions.code')->sort()->values()->all())->toBe(['sales.manage', 'sales.orders.accept', 'sales.orders.cancel', 'sales.orders.confirm', 'sales.orders.create', 'sales.orders.export', 'sales.orders.view']);
    $cleanup = require base_path('Modules/Access/database/migrations/2026_12_29_000066_remove_superseded_sales_grant.php');
    $cleanup->up();
    $cleanup->up();
    expect(Permission::where('organization_id', $org->id)->where('code', 'sales.manage')->exists())->toBeFalse()
        ->and($role->permissions()->pluck('permissions.code')->sort()->values()->all())->toBe(['access.client_purchase_claims.issue', 'access.client_purchase_claims.revoke', 'access.client_purchase_claims.revoke_binding', 'sales.orders.accept', 'sales.orders.cancel', 'sales.orders.confirm', 'sales.orders.create', 'sales.orders.export', 'sales.orders.view']);
});
