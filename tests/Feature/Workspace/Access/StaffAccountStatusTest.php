<?php

use App\Models\Membership;
use App\Models\User;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\AuditEvent;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;

it('suspends and restores only the selected staff membership with separately authorized audited operations', function (): void {
    $this->withoutVite();
    $owner = User::factory()->create();
    $worker = User::factory()->create();
    $officer = User::factory()->create();
    $otherOwner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Staff status', 'staff-status-test', 'XOF');
    $other = app(BootstrapOrganization::class)->handle($otherOwner, 'Other staff status', 'other-status-test', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    $member = Membership::create(['organization_id' => $org->id, 'user_id' => $worker->id, 'status' => 'active']);
    $otherMember = Membership::create(['organization_id' => $other->id, 'user_id' => $worker->id, 'status' => 'active']);
    $officerMember = Membership::create(['organization_id' => $org->id, 'user_id' => $officer->id, 'status' => 'active']);
    $officerRole = Role::create(['organization_id' => $org->id, 'code' => 'suspension_officer', 'title' => 'Suspension officer']);
    $workerRole = Role::query()->where('organization_id', $org->id)->where('code', 'member')->sole();
    foreach (['access.staff_accounts.view', 'access.staff_accounts.suspend'] as $code) {
        $permission = Permission::query()->where('organization_id', $org->id)->where('code', $code)->sole();
        $officerRole->permissions()->attach([$permission->id => ['organization_id' => $org->id]]);
    }
    app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $officerMember->id, 'role_id' => $officerRole->id]);
    $assignment = app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $member->id, 'role_id' => $workerRole->id]);
    $base = '/work/'.$org->slug.'/access/members/';
    $payload = ['status' => 'suspended', 'expected_status' => 'active', 'reason' => 'Synthetic administrative review'];
    $this->actingAs($officer)->patch($base.$actor->id.'/status', $payload)->assertForbidden();
    $this->patch($base.$officerMember->id.'/status', $payload)->assertForbidden();
    $this->patch($base.$otherMember->id.'/status', $payload)->assertNotFound();
    $this->patch($base.$member->id.'/status', array_diff_key($payload, ['reason' => true]))->assertSessionHasErrors('reason');
    $this->patch($base.$member->id.'/status', $payload)->assertRedirect();
    expect($member->fresh()->status)->toBe('suspended')->and($otherMember->fresh()->status)->toBe('active')->and($assignment->fresh()->ends)->toBeNull();
    $this->patch($base.$member->id.'/status', $payload)->assertSessionHasErrors('expected_status');
    $restore = ['status' => 'active', 'expected_status' => 'suspended', 'reason' => 'Synthetic review complete'];
    $this->patch($base.$member->id.'/status', $restore)->assertForbidden();
    $this->getJson('/work/'.$org->slug.'/access/staff-accounts/'.$member->id.'/history')->assertForbidden();
    $this->actingAs($worker)->get('/work/'.$org->slug.'/access/staff-accounts')->assertNotFound();
    $this->actingAs($owner)->patch($base.$member->id.'/status', $restore)->assertRedirect();
    expect($member->fresh()->status)->toBe('active')->and($otherMember->fresh()->status)->toBe('active');
    $history = '/work/'.$org->slug.'/access/staff-accounts/'.$member->id.'/history';
    $this->getJson($history)->assertOk()->assertJsonCount(2, 'events')->assertJsonPath('events.0.fromStatus', 'suspended')->assertJsonPath('events.0.toStatus', 'active')->assertJsonPath('events.0.reason', $restore['reason']);
    $invited = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'invited']);
    $this->patch($base.$invited->id.'/status', $restore)->assertSessionHasErrors('expected_status');
    $unverified = User::factory()->unverified()->create();
    $unverifiedMember = Membership::create(['organization_id' => $org->id, 'user_id' => $unverified->id, 'status' => 'suspended']);
    $this->patch($base.$unverifiedMember->id.'/status', $restore)->assertSessionHasErrors('status');
    $events = AuditEvent::query()->where('organization_id', $org->id)->where('entity', 'membership')->where('record_id', $member->id)->where('action', 'member.status_updated')->orderBy('id')->get();
    expect($events)->toHaveCount(2)->and($events[0]->changes)->toMatchArray(['from' => 'active', 'to' => 'suspended', 'reason' => $payload['reason']])->and($events[1]->changes)->toMatchArray(['from' => 'suspended', 'to' => 'active', 'reason' => $restore['reason']]);
});

it('registers membership status operations without automatically expanding staff read-only roles', function (): void {
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Status upgrade', 'status-upgrade-test', 'XOF');
    $administrator = Role::create(['organization_id' => $org->id, 'code' => 'status_administrator', 'title' => 'Status administrator']);
    $viewer = Role::create(['organization_id' => $org->id, 'code' => 'status_viewer', 'title' => 'Status viewer']);
    foreach ([[$administrator, 'members.manage'], [$viewer, 'access.staff_accounts.view']] as [$role, $code]) {
        $permission = Permission::query()->where('organization_id', $org->id)->where('code', $code)->sole();
        $role->permissions()->attach([$permission->id => ['organization_id' => $org->id]]);
    }
    $migration = require base_path('Modules/Access/database/migrations/2026_12_29_000044_register_staff_status_operations.php');
    $migration->up();
    $migration->up();
    expect($administrator->permissions()->pluck('code')->sort()->values()->all())->toBe(['access.staff_accounts.reactivate', 'access.staff_accounts.suspend', 'members.manage'])
        ->and($viewer->permissions()->pluck('code')->all())->toBe(['access.staff_accounts.view']);
});
