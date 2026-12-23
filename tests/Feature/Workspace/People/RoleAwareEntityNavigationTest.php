<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;

it('shares entity and country navigation capabilities for the selected membership only', function () {
    $owner = User::factory()->create();
    $otherOwner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Alpha Navigation QA', 'alpha-navigation-qa');
    $other = app(BootstrapOrganization::class)->handle($otherOwner, 'Bravo Navigation QA', 'bravo-navigation-qa');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
    $otherActor = Membership::query()->where('organization_id', $other->id)->where('user_id', $otherOwner->id)->sole();
    $provision = app(OrganizationProvisioning::class);
    $provision->addMember($other, $owner, 'Other volunteer', 'volunteer', $otherActor);

    $assertFlags = function (User $user, string $uri, bool $entities, bool $finance): void {
        $this->actingAs($user)->get($uri)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('workspace.navigation.canManageEntities', $entities)
            ->where('workspace.navigation.canReadFinance', $finance));
    };
    $assertFlags($owner, '/dashboard', true, true);
    $assertFlags($owner, "/work/{$other->slug}/people", false, false);

    foreach (['operations_officer', 'member', 'finance_officer'] as $code) {
        $user = User::factory()->create();
        $provision->addMember($org, $user, 'Navigation QA '.$code, $code, $actor);
        $finance = $code === 'finance_officer';
        $assertFlags($user, '/dashboard', $finance, $finance);
        if (! $finance) {
            $this->actingAs($user)->get("/work/{$org->slug}/access/entities")->assertForbidden();
            $this->actingAs($user)->get("/work/{$org->slug}/jurisdictions")->assertForbidden();
        }
    }

    foreach (['entities.manage', 'finance.manage'] as $code) {
        $user = User::factory()->create();
        $member = Membership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'status' => 'active']);
        $role = Role::create(['organization_id' => $org->id, 'code' => 'qa-'.str_replace('.', '-', $code), 'title' => 'Navigation QA '.$code]);
        $permission = Permission::query()->where('organization_id', $org->id)->where('code', $code)->sole();
        $role->permissions()->attach($permission->id, ['organization_id' => $org->id]);
        app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $member->id, 'role_id' => $role->id]);
        $assertFlags($user, '/dashboard', $code === 'entities.manage', $code === 'finance.manage');
        $denied = $code === 'entities.manage' ? 'jurisdictions' : 'access/entities';
        $this->actingAs($user)->get("/work/{$org->slug}/{$denied}")->assertForbidden();
    }
});
