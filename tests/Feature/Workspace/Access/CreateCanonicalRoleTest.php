<?php

use App\Models\Membership;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;

it('allows a specifically authorized role creator to create an empty independent role', function (): void {
    $this->withoutVite();
    $owner = User::factory()->create();
    $creator = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Role creation', 'role-creation', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
    $member = Membership::create(['organization_id' => $org->id, 'user_id' => $creator->id, 'status' => 'active']);
    $definition = Role::create(['organization_id' => $org->id, 'code' => 'creator', 'title' => 'Role creator']);
    foreach (['access.roles.view', 'access.roles.create'] as $code) {
        $permission = Permission::query()->where('organization_id', $org->id)->where('code', $code)->sole();
        $definition->permissions()->attach([$permission->id => ['organization_id' => $org->id]]);
    }
    app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $member->id, 'role_id' => $definition->id]);
    $path = '/work/'.$org->slug.'/access/roles';
    $this->actingAs($creator)->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canCreateRole', true)->where('canManageLegacyRoles', false));
    $this->post($path, ['code' => 'new_staff_role', 'title' => 'New staff role', 'directory' => true, 'permissions' => ['access.manage']])->assertRedirect();
    $role = Role::query()->where('organization_id', $org->id)->where('code', 'new_staff_role')->sole();
    expect($role->permissions()->count())->toBe(0)->and($role->assignments()->count())->toBe(0);
    $this->get($path.'?role='.$role->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('register.selected.directCodes', []));
    $this->postJson($path, ['code' => 'new_staff_role', 'title' => 'Duplicate'])->assertUnprocessable();
    $this->putJson($path.'/'.$role->id.'/permissions', ['permission_ids' => []])->assertForbidden();
    $member->update(['status' => 'suspended']);
    $this->postJson($path, ['code' => 'suspended_role', 'title' => 'Suspended'])->assertNotFound();
});
