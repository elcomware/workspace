<?php

use App\Models\Membership;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Role;

it('shares navigation permissions only for the organisation represented by the staff shell', function () {
    $bootstrap = app(BootstrapOrganization::class);
    $owner = User::factory()->create();
    $otherOwner = User::factory()->create();
    $unassigned = User::factory()->create();
    $staffOnly = User::factory()->create();
    $alpha = $bootstrap->handle($owner, 'Alpha Studio', 'alpha-studio');
    $bravo = $bootstrap->handle($otherOwner, 'Bravo Studio', 'bravo-studio');

    $volunteer = Membership::create(['organization_id' => $bravo->id, 'user_id' => $owner->id, 'status' => 'active']);
    $actor = Membership::query()->where('organization_id', $bravo->id)->where('user_id', $otherOwner->id)->firstOrFail();
    $role = Role::query()->where('organization_id', $bravo->id)->where('code', 'volunteer')->firstOrFail();
    app(GrantRoleAssignment::class)->handle($bravo, $actor, ['member_id' => $volunteer->id, 'role_id' => $role->id]);

    $staffMembership = Membership::create(['organization_id' => $bravo->id, 'user_id' => $staffOnly->id, 'status' => 'active']);
    app(GrantRoleAssignment::class)->handle($bravo, $actor, ['member_id' => $staffMembership->id, 'role_id' => $role->id]);

    $this->actingAs($owner)->get('/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('workspace.currentOrganization', null)
        ->where('workspace.permissions', [])
        ->where('workspace.organizations.0.slug', $alpha->slug)
        ->where('workspace.navigation.canManagePeople', true));
    $this->actingAs($owner)->get("/work/{$bravo->slug}/people")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('workspace.currentOrganization.slug', $bravo->slug)
        ->where('workspace.navigation.canManagePeople', false)
        ->where('canManage', false));
    $this->actingAs($staffOnly)->get('/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('workspace.currentOrganization', null)
        ->where('workspace.organizations.0.slug', $bravo->slug)
        ->where('workspace.navigation.canManagePeople', false));
    $this->actingAs($unassigned)->get('/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('workspace.navigation.canManagePeople', false));
});
