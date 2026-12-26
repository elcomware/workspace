<?php

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Team;
use Modules\Access\Models\TeamMember;
use Modules\Access\Models\Unit;

it('combines exact direct grants with tenant membership and explicit scope without widening other resources', function () {
    $owner = User::factory()->create();
    $staff = User::factory()->create();
    $organization = app(BootstrapOrganization::class)->handle($owner, 'Direct grants', 'direct-grants', 'XOF');
    $actor = Membership::query()->where('organization_id', $organization->id)->where('user_id', $owner->id)->sole();
    $member = Membership::create(['organization_id' => $organization->id, 'user_id' => $staff->id, 'status' => 'active']);
    $unit = Unit::create(['organization_id' => $organization->id, 'code' => 'ONE', 'name' => 'One']);
    $otherUnit = Unit::create(['organization_id' => $organization->id, 'code' => 'TWO', 'name' => 'Two']);
    $team = Team::create(['organization_id' => $organization->id, 'unit_id' => $unit->id, 'name' => 'First team']);
    $seat = TeamMember::create(['organization_id' => $organization->id, 'team_id' => $team->id, 'member_id' => $member->id, 'starts' => now()->subDay()->toDateString()]);
    $permission = Permission::query()->where('organization_id', $organization->id)->where('code', 'access.roles.view')->sole();
    $teamGrant = DB::table('member_permission_grants')->insertGetId(['organization_id' => $organization->id, 'member_id' => $member->id, 'permission_id' => $permission->id, 'team_id' => $team->id, 'granted_by' => $actor->id, 'starts_at' => now()->subHour(), 'reason' => 'Read role definitions']);
    $access = app(AccessControl::class);
    $unitGrant = DB::table('member_permission_grants')->insertGetId(['organization_id' => $organization->id, 'member_id' => $member->id, 'permission_id' => $permission->id, 'unit_id' => $otherUnit->id, 'granted_by' => $actor->id, 'starts_at' => now()->subHour(), 'reason' => 'Scoped unit view']);
    expect($access->hasPermission($staff, $organization, 'access.roles.view', $otherUnit->id))->toBeTrue();
    DB::table('member_permission_grants')->where('id', $unitGrant)->update(['revoked_at' => now(), 'revoked_by' => $actor->id, 'revocation_reason' => 'Closed scope']);
    DB::enableQueryLog();
    DB::flushQueryLog();
    expect($access->effectivePermissionCodes($member, $unit->id, $team->id))->toBe(['access.roles.view'])
        ->and(count(DB::getQueryLog()))->toBe(1);
    DB::disableQueryLog();

    expect($access->hasPermission($staff, $organization, 'access.roles.view'))->toBeFalse()
        ->and($access->hasPermission($staff, $organization, 'access.roles.view', $unit->id))->toBeFalse()
        ->and($access->hasPermission($staff, $organization, 'access.roles.view', $unit->id, $team->id))->toBeTrue()
        ->and($access->hasPermission($staff, $organization, 'access.roles.create', $unit->id, $team->id))->toBeFalse()
        ->and($access->hasPermission($staff, $organization, 'access.roles.view', $otherUnit->id, $team->id))->toBeFalse();
    $seat->update(['ends' => now()->subDay()->toDateString()]);
    expect($access->hasPermission($staff, $organization, 'access.roles.view', $unit->id, $team->id))->toBeFalse();
    DB::table('member_permission_grants')->where('id', $teamGrant)->update(['revoked_at' => now(), 'revoked_by' => $actor->id, 'revocation_reason' => 'No longer required']);
    $global = DB::table('member_permission_grants')->insertGetId(['organization_id' => $organization->id, 'member_id' => $member->id, 'permission_id' => $permission->id, 'granted_by' => $actor->id, 'starts_at' => now()->subHour(), 'reason' => 'Temporary read access']);
    expect($access->hasPermission($staff, $organization, 'access.roles.view'))->toBeTrue()
        ->and(DB::transaction(fn () => $access->lockGlobalPermission($organization, $member, 'access.roles.view'))->id)->toBe($member->id);
    DB::table('member_permission_grants')->where('id', $global)->update(['ends_at' => now()]);
    expect($access->hasPermission($staff, $organization, 'access.roles.view'))->toBeFalse();
    expect(fn () => DB::transaction(fn () => $access->lockGlobalPermission($organization, $member, 'access.roles.view')))->toThrow(AuthorizationException::class);
});
