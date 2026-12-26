<?php

use App\Models\Membership;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Access\Models\Unit;

it('shows tenant role definitions only with global canonical role-view permission', function (): void {
    $this->withoutVite();
    $owner = User::factory()->create();
    $readerUser = User::factory()->create(['email' => 'private-reader@example.test']);
    $assignmentUser = User::factory()->create();
    $outsider = User::factory()->create();
    $scopedUser = User::factory()->create();
    $organization = app(BootstrapOrganization::class)->handle($owner, 'Roles workbench', 'roles-workbench', 'XOF');
    $other = app(BootstrapOrganization::class)->handle($outsider, 'Different tenant', 'roles-other', 'XOF');
    $actor = Membership::query()->where('organization_id', $organization->id)->where('user_id', $owner->id)->sole();
    $reader = Membership::create(['organization_id' => $organization->id, 'user_id' => $readerUser->id, 'status' => 'active']);
    $assigner = Membership::create(['organization_id' => $organization->id, 'user_id' => $assignmentUser->id, 'status' => 'active']);
    $scoped = Membership::create(['organization_id' => $organization->id, 'user_id' => $scopedUser->id, 'status' => 'active']);
    $role = Role::create(['organization_id' => $organization->id, 'code' => 'role_reader', 'title' => 'Role reader']);
    $assignRole = Role::create(['organization_id' => $organization->id, 'code' => 'assignment_reader', 'title' => 'Assignment reader']);
    $foreign = Role::create(['organization_id' => $other->id, 'code' => 'foreign_role', 'title' => 'Foreign role']);
    $wildcard = Role::create(['organization_id' => $organization->id, 'code' => 'wildcard', 'title' => 'Wildcard role']);
    $unit = Unit::create(['organization_id' => $organization->id, 'code' => 'synthetic_unit', 'name' => 'Synthetic unit']);
    foreach ([[$role, 'access.roles.view'], [$assignRole, 'access.role_assignments.view'], [$wildcard, 'access.role_assignments.*']] as [$definition, $code]) {
        $permission = Permission::query()->where('organization_id', $organization->id)->where('code', $code)->sole();
        $definition->permissions()->attach([$permission->id => ['organization_id' => $organization->id]]);
    }
    app(GrantRoleAssignment::class)->handle($organization, $actor, ['member_id' => $reader->id, 'role_id' => $role->id]);
    app(GrantRoleAssignment::class)->handle($organization, $actor, ['member_id' => $assigner->id, 'role_id' => $assignRole->id]);
    app(GrantRoleAssignment::class)->handle($organization, $actor, ['member_id' => $scoped->id, 'role_id' => $role->id, 'unit_id' => $unit->id]);

    $path = '/work/'.$organization->slug.'/access/roles';
    $this->actingAs($outsider)->get($path)->assertNotFound();
    $this->actingAs($scopedUser)->get($path)->assertForbidden();
    $this->actingAs($assignmentUser)->get($path)->assertForbidden();
    $this->actingAs($readerUser)->get($path.'?role='.$role->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('access/roles')
        ->where('workspace.navigation.canViewRoles', true)
        ->where('register.selected.code', 'role_reader')->where('register.selected.directCodes', ['access.roles.view'])
        ->where('canViewAssignments', false)->where('register.selected.memberCount', null)
        ->missing('members')->missing('assignments')->missing('roles')->missing('permissions'));
    $this->get($path.'?role='.$foreign->id)->assertNotFound();
    $this->get($path.'?search=Role%20reader')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('register.total', 1)->where('register.rows.0.id', $role->id));
    $this->post($path, ['code' => 'unauthorized', 'title' => 'Unauthorized'])->assertForbidden();
    $this->get('/work/'.$organization->slug.'/access?tab=permissions')->assertRedirect($path);
    $this->get('/work/'.$organization->slug.'/access')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('roles', 0)->has('permissions', 0)->has('assignments', 0)->where('members.0.email', ''));

    $this->actingAs($owner)->get($path.'?role='.$role->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canViewAssignments', true)->where('register.selected.memberCount', 2));
    $this->get($path.'?role='.$wildcard->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('register.selected.directCodes', ['access.role_assignments.*'])
        ->where('register.selected.matrix', fn ($matrix) => collect($matrix)->firstWhere('resource', 'access.role_assignments')['operations']['revoke']['state'] === 'inherited'));
    $scoped->update(['status' => 'suspended']);
    $this->get($path.'?role='.$role->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('register.selected.memberCount', 1));
});
