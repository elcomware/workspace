<?php

use App\Models\Membership;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;

it('allows only current delegated operations to change a separate role and preserves legacy grants', function (): void {
    $this->withoutVite();
    $owner = User::factory()->create();
    $editor = User::factory()->create();
    $otherUser = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Role editing', 'role-editing', 'XOF');
    $other = app(BootstrapOrganization::class)->handle($otherUser, 'Other org', 'role-editing-other', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
    $editorMember = Membership::create(['organization_id' => $org->id, 'user_id' => $editor->id, 'status' => 'active']);
    $editorRole = Role::create(['organization_id' => $org->id, 'code' => 'role_editor', 'title' => 'Role editor']);
    $target = Role::create(['organization_id' => $org->id, 'code' => 'target', 'title' => 'Target role']);
    $foreign = Role::create(['organization_id' => $other->id, 'code' => 'foreign', 'title' => 'Foreign role']);
    foreach ([[$editorRole, 'access.roles.view'], [$editorRole, 'access.roles.update'], [$target, 'finance.manage']] as [$role, $code]) {
        $p = Permission::query()->where('organization_id', $org->id)->where('code', $code)->sole();
        $role->permissions()->attach([$p->id => ['organization_id' => $org->id]]);
    }
    app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $editorMember->id, 'role_id' => $editorRole->id]);
    $base = '/work/'.$org->slug.'/access/roles';
    $path = $base.'/'.$target->id.'/canonical-permissions';
    $revision = hash('sha256', 'finance.manage');
    $this->actingAs($editor)->get($base.'?role='.$target->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canUpdateRole', true)->where('register.selected.revision', $revision)->where('register.selected.editable', true)->where('editableCodes', ['access.roles.view', 'access.roles.update']));
    $payload = ['expected_revision' => $revision, 'reason' => 'Synthetic review', 'codes' => ['access.roles.view']];
    $this->putJson($path, array_replace($payload, ['codes' => ['access.roles.create']]))->assertForbidden();
    $this->putJson($path, array_replace($payload, ['codes' => ['access.roles.*']]))->assertForbidden();
    $this->putJson($path, array_replace($payload, ['codes' => ['finance.manage']]))->assertUnprocessable();
    $this->putJson($base.'/'.$foreign->id.'/canonical-permissions', $payload)->assertNotFound();
    $this->putJson($base.'/'.$editorRole->id.'/canonical-permissions', $payload)->assertForbidden();
    $this->putJson($path, $payload)->assertRedirect();
    expect($target->permissions()->orderBy('code')->pluck('code')->all())->toBe(['access.roles.view', 'finance.manage']);
    $this->putJson($path, $payload)->assertUnprocessable();
    $revision = hash('sha256', "access.roles.view\nfinance.manage");
    $this->actingAs($owner)->putJson($path, ['expected_revision' => $revision, 'reason' => 'Review wider scope', 'codes' => ['access.roles.manage']])->assertRedirect();
    expect($target->permissions()->orderBy('code')->pluck('code')->all())->toBe(['access.roles.manage', 'finance.manage']);
    $legacyPath = $base.'/'.$target->id.'/permissions';
    $legacyRevision = hash('sha256', "access.roles.manage\nfinance.manage");
    $currentIds = $target->permissions()->pluck('permissions.id')->all();
    $this->putJson($legacyPath, ['expected_revision' => $legacyRevision, 'permission_ids' => [...$currentIds, 999999]])->assertUnprocessable();
    $rootId = Permission::query()->where('organization_id', $org->id)->where('code', 'access.manage')->sole()->id;
    $this->putJson($legacyPath, ['expected_revision' => $legacyRevision, 'permission_ids' => [...$currentIds, $rootId]])->assertForbidden();
    $this->putJson($legacyPath, ['expected_revision' => $revision, 'permission_ids' => $currentIds])->assertUnprocessable();
    $this->putJson($legacyPath, ['expected_revision' => $legacyRevision, 'permission_ids' => $currentIds])->assertRedirect();
    $protected = Role::query()->where('organization_id', $org->id)->where('code', 'executive_director')->sole();
    $this->putJson($base.'/'.$protected->id.'/canonical-permissions', $payload)->assertForbidden();
    $editorMember->update(['status' => 'suspended']);
    $this->actingAs($editor)->putJson($path, $payload)->assertNotFound();
});
