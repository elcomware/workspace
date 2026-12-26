<?php

use App\Models\Membership;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Access\Models\Team;
use Modules\Access\Models\TeamMember;
use Modules\Access\Models\Unit;

it('separates staff accounts from role administration and other tenants', function (): void {
    $this->withoutVite();
    $owner = User::factory()->create(['name' => 'Synthetic owner']);
    $reader = User::factory()->create(['name' => 'Staff reader']);
    $scoped = User::factory()->create(['name' => 'Scoped reader']);
    $roleReader = User::factory()->create(['name' => 'Role reader']);
    $foreign = User::factory()->create(['email' => 'foreign@example.test']);
    $org = app(BootstrapOrganization::class)->handle($owner, 'Staff accounts', 'staff-accounts-test', 'XOF');
    $other = app(BootstrapOrganization::class)->handle($foreign, 'Other staff', 'other-staff-test', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    $foreignMember = Membership::query()->where('organization_id', $other->id)->sole();
    $role = Role::create(['organization_id' => $org->id, 'code' => 'staff_reader', 'title' => 'Staff reader']);
    $roleView = Role::create(['organization_id' => $org->id, 'code' => 'role_reader', 'title' => 'Role reader']);
    foreach ([[$role, 'access.staff_accounts.view'], [$roleView, 'access.roles.view']] as [$definition, $code]) {
        $permission = Permission::query()->where('organization_id', $org->id)->where('code', $code)->sole();
        $definition->permissions()->attach([$permission->id => ['organization_id' => $org->id]]);
    }
    $member = Membership::create(['organization_id' => $org->id, 'user_id' => $reader->id, 'status' => 'active']);
    $scopeMember = Membership::create(['organization_id' => $org->id, 'user_id' => $scoped->id, 'status' => 'active']);
    $roleMember = Membership::create(['organization_id' => $org->id, 'user_id' => $roleReader->id, 'status' => 'active']);
    $unit = Unit::create(['organization_id' => $org->id, 'code' => 'test_unit', 'name' => 'Test unit']);
    app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $member->id, 'role_id' => $role->id]);
    $team = Team::create(['organization_id' => $org->id, 'unit_id' => $unit->id, 'name' => 'Current team']);
    TeamMember::create(['organization_id' => $org->id, 'team_id' => $team->id, 'member_id' => $member->id, 'starts' => now()->toDateString()]);
    app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $scopeMember->id, 'role_id' => $role->id, 'unit_id' => $unit->id]);
    app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $roleMember->id, 'role_id' => $roleView->id]);
    $path = '/work/'.$org->slug.'/access/staff-accounts';
    $this->actingAs($foreign)->get($path)->assertNotFound();
    $this->actingAs($scoped)->get($path)->assertForbidden();
    $this->actingAs($roleReader)->get($path)->assertForbidden();
    $this->actingAs($reader)->get($path.'?member='.$member->id)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('access/staff-accounts')
        ->where('workspace.navigation.canViewStaffAccounts', true)->where('register.total', 4)->where('register.selected.name', 'Staff reader')
        ->where('register.selected.status', 'active')->where('register.selected.teams.0.name', 'Current team')->where('register.selected.email', $reader->email)->where('register.selected.roleAssignments', null)->where('register.selected.individualGrants', null)
        ->missing('register.selected.userId')->missing('register.selected.password')->missing('register.selected.twoFactorSecret'));
    $this->get($path.'?member='.$foreignMember->id)->assertNotFound();
    $this->get($path.'?search=Staff%20reader')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('register.total', 1));
    $this->actingAs($owner)->get($path.'?member='.$member->id)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('register.selected.roleAssignments.0.role', 'Staff reader')->where('register.selected.roleAssignments.0.scope', 'organization')->has('register.selected.individualGrants', 0));
    $scopeMember->update(['status' => 'suspended']);
    $this->get($path.'?status=suspended')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('register.total', 1)->where('register.rows.0.id', $scopeMember->id)->where('register.stats.suspended', 1));
    expect(Role::query()->where('organization_id', $org->id)->where('code', 'people_officer')->sole()->permissions()->pluck('code'))->toContain('access.staff_accounts.view');
});

it('migrates only concrete staff account viewing for previous membership administrators', function (): void {
    $user = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($user, 'Staff upgrade', 'staff-upgrade-test', 'XOF');
    $memberManager = Role::create(['organization_id' => $org->id, 'code' => 'member_manager', 'title' => 'Member manager']);
    $roleManager = Role::create(['organization_id' => $org->id, 'code' => 'role_manager', 'title' => 'Role manager']);
    foreach ([[$memberManager, 'members.manage'], [$roleManager, 'roles.manage']] as [$role, $code]) {
        $permission = Permission::query()->where('organization_id', $org->id)->where('code', $code)->sole();
        $role->permissions()->attach([$permission->id => ['organization_id' => $org->id]]);
    }
    $migration = require base_path('Modules/Access/database/migrations/2026_12_29_000043_register_staff_account_view.php');
    $migration->up();
    $migration->up();
    expect($memberManager->permissions()->pluck('code')->sort()->values()->all())->toBe(['access.staff_accounts.view', 'members.manage'])
        ->and($roleManager->permissions()->pluck('code')->all())->toBe(['roles.manage']);
});
