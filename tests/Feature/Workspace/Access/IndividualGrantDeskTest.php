<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;

it('serves the individual grant desk only to authorized users and enforces real scoped writes', function () {
    $this->withoutVite();
    $owner = User::factory()->create();
    $memberUser = User::factory()->create(['name' => 'Synthetic grant recipient']);
    $readOnly = User::factory()->create();
    $organization = app(BootstrapOrganization::class)->handle($owner, 'Grant workbench', 'grant-workbench', 'XOF');
    $actor = Membership::query()->where('organization_id', $organization->id)->where('user_id', $owner->id)->sole();
    $member = Membership::create(['organization_id' => $organization->id, 'user_id' => $memberUser->id, 'status' => 'active']);
    $reader = Membership::create(['organization_id' => $organization->id, 'user_id' => $readOnly->id, 'status' => 'active']);
    $role = Role::create(['organization_id' => $organization->id, 'code' => 'grant_reader', 'title' => 'Grant reader']);
    $view = Permission::query()->where('organization_id', $organization->id)->where('code', 'access.individual_grants.view')->sole();
    $permission = Permission::query()->where('organization_id', $organization->id)->where('code', 'access.roles.view')->sole();
    $role->permissions()->attach([$view->id => ['organization_id' => $organization->id]]);
    app(GrantRoleAssignment::class)->handle($organization, $actor, ['member_id' => $reader->id, 'role_id' => $role->id]);
    $path = '/work/'.$organization->slug.'/access/grants';
    $payload = ['member_id' => $member->id, 'permission_id' => $permission->id, 'reason' => 'Synthetic grant'];
    $this->actingAs($memberUser)->get($path)->assertForbidden();
    $this->actingAs($readOnly)->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('access/individual-grants')->where('canCreate', false)->where('canRevoke', false)->where('workspace.navigation.canViewIndividualGrants', true)->where('register.total', 0));
    $this->post($path, $payload)->assertForbidden();
    $this->getJson($path.'/choices?kind=member&search=Synthetic')->assertForbidden();
    $this->actingAs($owner)->getJson($path.'/choices?kind=member&search=Synthetic')->assertOk()->assertJsonPath('choices.0.value', $member->id);
    $this->post($path, $payload)->assertRedirect();
    $grantId = DB::table('member_permission_grants')->where('organization_id', $organization->id)->value('id');
    $this->get($path.'?grant='.$grantId)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('access/individual-grants')->where('register.total', 1)->where('register.selected.code', 'access.roles.view')->where('register.selected.state', 'active')->where('register.selected.effectiveWithGrant', true)->where('register.selected.effectiveWithoutGrant', false)->where('canCreate', true)->where('canRevoke', true));
    $this->get($path.'?state[]=active&search=Synthetic')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('register.total', 1));
    $this->get($path.'?state[]=revoked')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('register.total', 0));
    $this->get($path.'?grant=999999')->assertNotFound();
    $this->actingAs($readOnly)->post($path.'/'.$grantId.'/revoke', ['reason' => 'Not allowed'])->assertForbidden();
    $this->actingAs($owner)->post($path.'/'.$grantId.'/revoke', ['reason' => 'Review finished'])->assertRedirect();
    $this->get($path.'?grant='.$grantId)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('register.selected.state', 'revoked')->where('register.selected.effectiveWithGrant', false)->where('register.selected.effectiveWithoutGrant', false));
});
