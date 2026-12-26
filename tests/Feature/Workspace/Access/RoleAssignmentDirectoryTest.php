<?php

use App\Models\Membership;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Access\Models\RoleAssignment;

it('lists only tenant role assignments with separate global viewing authority', function (): void {
    $this->withoutVite();
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Assignment register', 'assignment-register', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    $readerUser = User::factory()->create(['name' => 'Assignment reader']);
    $reader = Membership::create(['organization_id' => $org->id, 'user_id' => $readerUser->id, 'status' => 'active']);
    $role = Role::create(['organization_id' => $org->id, 'code' => 'assignment_reader', 'title' => 'Assignment reader']);
    $permission = Permission::query()->where('organization_id', $org->id)->where('code', 'access.role_assignments.view')->sole();
    $role->permissions()->attach([$permission->id => ['organization_id' => $org->id]]);
    $assignment = app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $reader->id, 'role_id' => $role->id]);
    $otherOwner = User::factory()->create();
    $other = app(BootstrapOrganization::class)->handle($otherOwner, 'Other assignment register', 'other-assignment-register', 'XOF');
    $foreign = RoleAssignment::query()->where('organization_id', $other->id)->firstOrFail();
    $path = '/work/'.$org->slug.'/access/role-assignments';
    $this->actingAs($readerUser)->get($path.'?search=Assignment%20reader&assignment='.$assignment->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('access/role-assignments')
        ->where('workspace.navigation.canViewRoleAssignments', true)->where('register.total', 1)->where('register.rows.0.id', $assignment->id)
        ->where('register.selected.scope', 'organization')->where('register.selected.member', 'Assignment reader')->where('canCreate', false)->where('canRevoke', false));
    $this->getJson($path.'/choices?kind=role')->assertForbidden();
    $this->get($path.'?assignment='.$foreign->id)->assertNotFound();
    $this->actingAs($otherOwner)->get($path)->assertNotFound();
    $this->actingAs($owner)->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canCreate', true)->where('canRevoke', true));
    $this->getJson($path.'/choices?kind=role&search=Assignment%20reader')->assertOk()->assertJsonPath('choices.0.value', $role->id)->assertJsonCount(1, 'choices');
    $this->getJson($path.'/choices?kind=role&search=executive_director')->assertOk()->assertJsonCount(0, 'choices');
    $this->getJson($path.'/choices?kind=member&search=Assignment%20reader')->assertOk()->assertJsonPath('choices.0.value', $reader->id)->assertJsonCount(1, 'choices');
    $this->get($path.'?assignment='.$assignment->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('register.selected.canEnd', true));
    $this->delete($path.'/'.$assignment->id)->assertRedirect();
    $this->get($path.'?assignment='.$assignment->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('register.selected.state', 'ended')->where('register.selected.canEnd', false));
});
