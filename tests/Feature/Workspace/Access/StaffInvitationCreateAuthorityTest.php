<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\AcceptInvitation;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\CreateInvitation;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Access\Models\RoleAssignment;

it('binds invitation creation and acceptance to current canonical delegation without duplicate grants', function (): void {
    $this->withoutVite();
    $owner = User::factory()->create();
    $officer = User::factory()->create();
    $recipient = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Invite authority', 'invite-authority-test', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    $staff = Membership::create(['organization_id' => $org->id, 'user_id' => $officer->id, 'status' => 'active']);
    $role = Role::create(['organization_id' => $org->id, 'code' => 'invite_creator', 'title' => 'Invite creator']);
    $empty = Role::create(['organization_id' => $org->id, 'code' => 'invite_empty', 'title' => 'Invite empty']);
    $protected = Role::query()->where('organization_id', $org->id)->where('code', 'executive_director')->sole();
    foreach (['access.staff_invitations.view', 'access.staff_invitations.create', 'invitations.manage'] as $code) {
        $p = Permission::query()->where('organization_id', $org->id)->where('code', $code)->sole();
        $role->permissions()->attach([$p->id => ['organization_id' => $org->id]]);
    }
    app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $staff->id, 'role_id' => $role->id]);
    $path = '/work/'.$org->slug.'/access/staff-invitations';
    $this->actingAs($officer)->getJson($path.'/choices?kind=role&search=Invite%20empty')->assertOk()->assertJsonPath('choices.0.value', $empty->id);
    $this->getJson($path.'/choices?kind=role&search=executive_director')->assertOk()->assertJsonCount(0, 'choices');
    $create = app(CreateInvitation::class);
    expect(fn () => $create->handle($org, $actor, ['email' => $recipient->email, 'role_id' => $protected->id]))->toThrow(ValidationException::class);
    $invite = $create->handle($org, $staff, ['email' => $recipient->email, 'role_id' => $empty->id]);
    $createPermission = Permission::query()->where('organization_id', $org->id)->where('code', 'access.staff_invitations.create')->sole();
    $role->permissions()->detach($createPermission->id);
    $this->post('/work/'.$org->slug.'/access/invitations', ['email' => 'other@example.test', 'role_id' => $empty->id])->assertForbidden();
    expect(fn () => app(AcceptInvitation::class)->handle($recipient, $invite['plainToken']))->toThrow(ValidationException::class);
    $this->assertDatabaseMissing('memberships', ['organization_id' => $org->id, 'user_id' => $recipient->id]);
    $existing = Membership::create(['organization_id' => $org->id, 'user_id' => $recipient->id, 'status' => 'active']);
    app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $existing->id, 'role_id' => $empty->id]);
    $second = $create->handle($org, $actor, ['email' => $recipient->email, 'role_id' => $empty->id]);
    app(AcceptInvitation::class)->handle($recipient, $second['plainToken']);
    expect(RoleAssignment::query()->where('organization_id', $org->id)->where('member_id', $existing->id)->where('role_id', $empty->id)->count())->toBe(1)->and($second['invitation']->fresh()->accepted_at)->not->toBeNull();
});
