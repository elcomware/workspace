<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Role;
use Modules\Access\Models\Unit;

it('installs all 14 chapter 01 access and asset tables', function () {
    $tables = [
        'assets',
        'locations',
        'units',
        'teams',
        'team_members',
        'roles',
        'permissions',
        'role_permissions',
        'role_assignments',
        'invitations',
        'member_profiles',
        'audit_events',
        'approval_requests',
        'approval_steps',
    ];

    foreach ($tables as $table) {
        expect(Schema::hasTable($table))->toBeTrue("Expected table [{$table}] to exist.");
    }
});

it('isolates two organisations with different permissions for the same user', function () {
    $bootstrap = app(BootstrapOrganization::class);
    $assign = app(GrantRoleAssignment::class);

    $alice = User::factory()->create();
    $bravoDirector = User::factory()->create();
    $outsider = User::factory()->create();

    $alpha = $bootstrap->handle($alice, 'Alpha Studio', 'alpha-studio', 'XOF');
    $bravo = $bootstrap->handle($bravoDirector, 'Bravo Agency', 'bravo-agency', 'EUR');

    $aliceInBravo = Membership::create([
        'organization_id' => $bravo->id,
        'user_id' => $alice->id,
        'status' => 'active',
    ]);
    $directorInBravo = Membership::query()
        ->where('organization_id', $bravo->id)
        ->where('user_id', $bravoDirector->id)
        ->firstOrFail();
    $volunteerRole = Role::query()
        ->where('organization_id', $bravo->id)
        ->where('code', 'volunteer')
        ->firstOrFail();

    $assign->handle($bravo, $directorInBravo, [
        'member_id' => $aliceInBravo->id,
        'role_id' => $volunteerRole->id,
    ]);

    // Alice has full access in Alpha
    $this->actingAs($alice)
        ->get("/work/{$alpha->slug}/access")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('access/index')
            ->where('organization.slug', 'alpha-studio')
            ->where('capabilities.manageUnits', true)
            ->where('capabilities.manageRoles', true)
            ->where('capabilities.viewAudit', true));

    // Alice is a read-only volunteer in Bravo
    $this->actingAs($alice)
        ->get("/work/{$bravo->slug}/access")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('organization.slug', 'bravo-agency')
            ->where('capabilities.manageUnits', false)
            ->where('capabilities.manageRoles', false)
            ->where('capabilities.viewAudit', false));

    // Alice cannot mutate Bravo
    $this->actingAs($alice)
        ->post("/work/{$bravo->slug}/access/units", ['code' => 'HACK', 'name' => 'Nope'])
        ->assertForbidden();

    // Outsider receives 404 for Alpha and Bravo
    $this->actingAs($outsider)->get("/work/{$alpha->slug}/access")->assertNotFound();
    $this->actingAs($outsider)->get("/work/{$bravo->slug}/access")->assertNotFound();

    // Suspending membership immediately revokes access
    $aliceInBravo->update(['status' => 'suspended']);
    $this->actingAs($alice)->get("/work/{$bravo->slug}/access")->assertNotFound();
});

it('rejects cross-organisation forged foreign keys', function () {
    $bootstrap = app(BootstrapOrganization::class);
    $alice = User::factory()->create();
    $bob = User::factory()->create();

    $alpha = $bootstrap->handle($alice, 'Alpha Org', 'alpha-org', 'XOF');
    $bravo = $bootstrap->handle($bob, 'Bravo Org', 'bravo-org', 'XOF');

    $bravoUnit = Unit::create([
        'organization_id' => $bravo->id,
        'code' => 'BRV',
        'name' => 'Bravo Unit',
    ]);
    $bravoRole = Role::query()->where('organization_id', $bravo->id)->firstOrFail();
    $bravoMember = Membership::query()->where('organization_id', $bravo->id)->firstOrFail();

    $this->actingAs($alice)
        ->postJson("/work/{$alpha->slug}/access/units", [
            'code' => 'BAD',
            'name' => 'Forged Parent',
            'parent_id' => $bravoUnit->id,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('parent_id');

    $this->actingAs($alice)
        ->postJson("/work/{$alpha->slug}/access/role-assignments", [
            'member_id' => $bravoMember->id,
            'role_id' => $bravoRole->id,
        ])
        ->assertUnprocessable();
});
