<?php

use App\Models\Membership;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Role;
use Modules\Access\Models\Unit;

it('shares navigation permissions only for the organisation represented by the staff shell', function () {
    $bootstrap = app(BootstrapOrganization::class);
    $owner = User::factory()->create();
    $otherOwner = User::factory()->create();
    $unassigned = User::factory()->create();
    $staffOnly = User::factory()->create();
    $operations = User::factory()->create();
    $alpha = $bootstrap->handle($owner, 'Alpha Studio', 'alpha-studio');
    $bravo = $bootstrap->handle($otherOwner, 'Bravo Studio', 'bravo-studio');

    $volunteer = Membership::create(['organization_id' => $bravo->id, 'user_id' => $owner->id, 'status' => 'active']);
    $actor = Membership::query()->where('organization_id', $bravo->id)->where('user_id', $otherOwner->id)->firstOrFail();
    $role = Role::query()->where('organization_id', $bravo->id)->where('code', 'volunteer')->firstOrFail();
    app(GrantRoleAssignment::class)->handle($bravo, $actor, ['member_id' => $volunteer->id, 'role_id' => $role->id]);

    $staffMembership = Membership::create(['organization_id' => $bravo->id, 'user_id' => $staffOnly->id, 'status' => 'active']);
    app(GrantRoleAssignment::class)->handle($bravo, $actor, ['member_id' => $staffMembership->id, 'role_id' => $role->id]);

    $operationsMembership = Membership::create(['organization_id' => $bravo->id, 'user_id' => $operations->id, 'status' => 'active']);
    $operationsRole = Role::query()->where('organization_id', $bravo->id)->where('code', 'operations_officer')->firstOrFail();
    app(GrantRoleAssignment::class)->handle($bravo, $actor, ['member_id' => $operationsMembership->id, 'role_id' => $operationsRole->id]);

    $this->actingAs($owner)->get('/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('workspace.currentOrganization', null)
        ->where('workspace.permissions', [])
        ->where('workspace.organizations.0.slug', $alpha->slug)
        ->where('workspace.navigation.canManagePeople', true)
        ->where('workspace.navigation.canAssignTasks', true));
    $this->actingAs($owner)->get("/work/{$bravo->slug}/people")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('workspace.currentOrganization.slug', $bravo->slug)
        ->where('workspace.navigation.canManagePeople', false)
        ->where('workspace.navigation.canAssignTasks', false)
        ->where('canManage', false));
    $this->actingAs($owner)->get("/dashboard?view=mine&organization={$bravo->slug}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('dashboard/personal-desk')
        ->where('overview.organization.slug', $bravo->slug)
        ->where('workspace.currentOrganization.slug', $bravo->slug)
        ->where('workspace.navigation.canManagePeople', false)
        ->where('workspace.navigation.canOverseeContributions', false));
    $this->actingAs($owner)->get("/dashboard?view=mine&organization={$alpha->slug}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('workspace.currentOrganization.slug', $alpha->slug)
        ->where('workspace.navigation.canManagePeople', true)
        ->where('workspace.navigation.canOverseeContributions', true));
    Unit::create(['organization_id' => $bravo->id, 'code' => 'QA', 'name' => 'QA Lead', 'lead_id' => $volunteer->id]);
    $this->actingAs($owner)->get("/dashboard?view=mine&organization={$bravo->slug}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('workspace.navigation.canManagePeople', false)
        ->where('workspace.navigation.canOverseeContributions', true));
    $this->actingAs($staffOnly)->get("/dashboard?view=mine&organization={$alpha->slug}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('overview', null)
        ->where('workspace.currentOrganization', null)
        ->where('workspace.navigation.canOverseeContributions', false));
    $this->actingAs($staffOnly)->get('/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('workspace.currentOrganization', null)
        ->where('workspace.organizations.0.slug', $bravo->slug)
        ->where('workspace.navigation.canManagePeople', false)
        ->where('workspace.navigation.canAssignTasks', false));
    $this->actingAs($unassigned)->get('/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('workspace.navigation.canManagePeople', false)
        ->where('workspace.navigation.canAssignTasks', false));
    $this->actingAs($operations)->get('/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('workspace.navigation.canManagePeople', false)
        ->where('workspace.navigation.canAssignTasks', true));
    $this->actingAs($operations)->get("/work/{$bravo->slug}/people?view=team")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('canAssignTasks', true)
        ->where('workspace.navigation.canAssignTasks', true));
    $this->actingAs($staffOnly)->get("/work/{$bravo->slug}/people?view=team")->assertRedirect(route('people.index', ['organization' => $bravo->slug, 'view' => 'organisation']));
});
