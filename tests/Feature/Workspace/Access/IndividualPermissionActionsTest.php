<?php

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantIndividualPermission;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Actions\RevokeIndividualPermission;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Access\Models\Unit;

it('grants and revokes a concrete individual permission without altering the recipients roles', function () {
    $owner = User::factory()->create();
    $staff = User::factory()->create();
    $organization = app(BootstrapOrganization::class)->handle($owner, 'Grant desk', 'grant-desk', 'XOF');
    $actor = Membership::query()->where('organization_id', $organization->id)->where('user_id', $owner->id)->sole();
    $member = Membership::create(['organization_id' => $organization->id, 'user_id' => $staff->id, 'status' => 'active']);
    $unit = Unit::create(['organization_id' => $organization->id, 'code' => 'ONE', 'name' => 'One']);
    $permission = Permission::query()->where('organization_id', $organization->id)->where('code', 'access.roles.view')->sole();
    $wildcard = Permission::query()->where('organization_id', $organization->id)->where('code', 'access.roles.*')->sole();
    $service = app(GrantIndividualPermission::class);
    $revoke = app(RevokeIndividualPermission::class);
    $data = ['member_id' => $member->id, 'permission_id' => $permission->id, 'unit_id' => $unit->id, 'starts_at' => now()->subMinute()->toIso8601String(), 'ends_at' => now()->addDay()->toIso8601String(), 'reason' => 'Temporary role review'];
    $before = DB::table('role_assignments')->count();
    expect(fn () => $service->handle($organization, $member, $data))->toThrow(AuthorizationException::class);
    expect(fn () => $service->handle($organization, $actor, array_replace($data, ['permission_id' => $wildcard->id])))->toThrow(ValidationException::class);
    expect(fn () => $service->handle($organization, $actor, array_replace($data, ['member_id' => $actor->id])))->toThrow(ValidationException::class);
    $grantId = $service->handle($organization, $actor, $data);
    expect(DB::table('role_assignments')->count())->toBe($before)
        ->and(app(AccessControl::class)->hasPermission($staff, $organization, 'access.roles.view', $unit->id))->toBeTrue()
        ->and(app(AccessControl::class)->hasPermission($staff, $organization, 'access.roles.create', $unit->id))->toBeFalse();
    expect(fn () => $service->handle($organization, $actor, $data))->toThrow(ValidationException::class);
    expect(DB::table('member_permission_grants')->count())->toBe(1);
    $revoke->handle($organization, $actor, $grantId, 'Review finished');
    expect(app(AccessControl::class)->hasPermission($staff, $organization, 'access.roles.view', $unit->id))->toBeFalse()
        ->and(DB::table('member_permission_grants')->where('id', $grantId)->value('revocation_reason'))->toBe('Review finished');
    expect(DB::table('audit_events')->where('organization_id', $organization->id)->whereIn('action', ['access.individual_grant.created', 'access.individual_grant.revoked'])->count())->toBe(2);
});

it('requires both delegation authority and the concrete operation being granted', function () {
    $owner = User::factory()->create();
    $delegate = User::factory()->create();
    $staff = User::factory()->create();
    $organization = app(BootstrapOrganization::class)->handle($owner, 'Limited grant desk', 'limited-grants', 'XOF');
    $ownerMember = Membership::query()->where('organization_id', $organization->id)->where('user_id', $owner->id)->sole();
    $actor = Membership::create(['organization_id' => $organization->id, 'user_id' => $delegate->id, 'status' => 'active']);
    $member = Membership::create(['organization_id' => $organization->id, 'user_id' => $staff->id, 'status' => 'active']);
    $role = Role::create(['organization_id' => $organization->id, 'code' => 'grant_delegate', 'title' => 'Grant delegate']);
    $authority = Permission::query()->where('organization_id', $organization->id)->where('code', 'access.individual_grants.create')->sole();
    $target = Permission::query()->where('organization_id', $organization->id)->where('code', 'access.roles.update')->sole();
    $role->permissions()->attach([$authority->id => ['organization_id' => $organization->id]]);
    app(GrantRoleAssignment::class)->handle($organization, $ownerMember, ['member_id' => $actor->id, 'role_id' => $role->id]);
    expect(fn () => app(GrantIndividualPermission::class)->handle($organization, $actor, ['member_id' => $member->id, 'permission_id' => $target->id, 'reason' => 'Permitted concrete operation']))->toThrow(AuthorizationException::class);
    expect(DB::table('member_permission_grants')->count())->toBe(0);
    $role->permissions()->attach([$target->id => ['organization_id' => $organization->id]]);
    $grantId = app(GrantIndividualPermission::class)->handle($organization, $actor, ['member_id' => $member->id, 'permission_id' => $target->id, 'reason' => 'Permitted concrete operation']);
    expect($grantId)->toBeGreaterThan(0);
    expect(app(AccessControl::class)->hasPermission($staff, $organization, 'access.roles.update'))->toBeTrue();
    expect(fn () => app(RevokeIndividualPermission::class)->handle($organization, $actor, $grantId, 'Not authorized to revoke'))->toThrow(AuthorizationException::class);
    expect(DB::table('member_permission_grants')->where('id', $grantId)->value('revoked_at'))->toBeNull();
});
