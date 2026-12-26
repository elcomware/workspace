<?php

use App\Contracts\Access\MembershipScopes;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Access\Models\RoleAssignment;
use Modules\Access\Models\Team;
use Modules\Access\Models\TeamMember;
use Modules\Access\Models\Unit;
use Modules\Access\Services\AccessContext;

it('keeps team-scoped roles out of global and other-team permissions and honours membership expiry', function (): void {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Team scoped roles', 'team-scoped-roles', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    $user = User::factory()->create();
    $member = Membership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'status' => 'active']);
    $unit = Unit::create(['organization_id' => $org->id, 'code' => 'A', 'name' => 'Unit A']);
    $team = Team::create(['organization_id' => $org->id, 'unit_id' => $unit->id, 'name' => 'Team One']);
    $otherTeam = Team::create(['organization_id' => $org->id, 'unit_id' => $unit->id, 'name' => 'Team Two']);
    $membership = TeamMember::create(['organization_id' => $org->id, 'team_id' => $team->id, 'member_id' => $member->id, 'starts' => now()->subDay()]);
    $role = Role::create(['organization_id' => $org->id, 'code' => 'team_reviewer', 'title' => 'Team reviewer']);
    $permission = Permission::query()->where('organization_id', $org->id)->where('code', 'access.roles.view')->sole();
    $role->permissions()->attach([$permission->id => ['organization_id' => $org->id]]);
    $path = '/work/'.$org->slug.'/access/role-assignments';
    $payload = ['member_id' => $member->id, 'role_id' => $role->id, 'team_id' => $team->id];
    $this->actingAs($owner)->postJson($path, $payload + ['unit_id' => $unit->id])->assertUnprocessable();
    $this->postJson($path, array_replace($payload, ['member_id' => $actor->id]))->assertUnprocessable();
    $this->postJson($path, array_replace($payload, ['team_id' => $otherTeam->id]))->assertUnprocessable();
    $this->post($path, $payload)->assertRedirect();
    $assignment = RoleAssignment::query()->where('organization_id', $org->id)->where('member_id', $member->id)->where('role_id', $role->id)->sole();
    expect($assignment->team_id)->toBe($team->id)->and($assignment->unit_id)->toBeNull();
    $this->postJson($path, $payload)->assertUnprocessable();
    $root = Role::query()->where('organization_id', $org->id)->where('code', 'executive_director')->sole();
    $this->postJson($path, array_replace($payload, ['role_id' => $root->id]))->assertForbidden();
    $assignerUser = User::factory()->create();
    $assigner = Membership::create(['organization_id' => $org->id, 'user_id' => $assignerUser->id, 'status' => 'active']);
    $assignerRole = Role::create(['organization_id' => $org->id, 'code' => 'assigner', 'title' => 'Assigner']);
    $assignerPermission = Permission::query()->where('organization_id', $org->id)->where('code', 'access.role_assignments.create')->sole();
    $assignerRole->permissions()->attach([$assignerPermission->id => ['organization_id' => $org->id]]);
    app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $assigner->id, 'role_id' => $assignerRole->id]);
    $this->actingAs($assignerUser)->postJson($path, $payload)->assertForbidden();
    expect(app(MembershipScopes::class)->forMember($member))->toBe(['roleIds' => [], 'teamIds' => [$team->id], 'unitIds' => []]);
    $access = app(AccessContext::class);
    expect($access->hasPermission($user, $org, 'access.roles.view'))->toBeFalse()
        ->and($access->hasPermission($user, $org, 'access.roles.view', $unit->id))->toBeFalse()
        ->and($access->hasPermission($user, $org, 'access.roles.view', $unit->id, $otherTeam->id))->toBeFalse()
        ->and($access->hasPermission($user, $org, 'access.roles.view', $unit->id, $team->id))->toBeTrue();
    expect(fn () => DB::transaction(fn () => $access->lockGlobalPermission($org, $member, 'access.roles.view')))->toThrow(AuthorizationException::class);
    $membership->update(['ends' => now()->subDay()]);
    expect($access->hasPermission($user, $org, 'access.roles.view', $unit->id, $team->id))->toBeFalse();
    expect(app(MembershipScopes::class)->forMember($member))->toBe(['roleIds' => [], 'teamIds' => [], 'unitIds' => []]);
    $this->actingAs($user)->get('/work/'.$org->slug.'/access/roles')->assertForbidden();
    $this->actingAs($owner)->delete($path.'/'.$assignment->id)->assertRedirect();
    expect($assignment->fresh()->ends)->not->toBeNull();
});
