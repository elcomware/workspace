<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Modules\Access\Jobs\SendStaffPasswordReset;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;

it('queues a recipient-owned reset without changing credentials or membership and denies other staff', function (): void {
    $this->withoutVite();
    Queue::fake();
    Notification::fake();
    $owner = User::factory()->create();
    $staff = User::factory()->create();
    $provision = app(OrganizationProvisioning::class);
    $org = $provision->bootstrap($owner, 'Staff security', 'staff-security');
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    $target = $provision->addMember($org, $staff, $staff->name, 'member', $actor);
    $path = '/work/'.$org->slug.'/access/staff-accounts/'.$target->id.'/password-reset';
    $old = $staff->password;
    $this->actingAs($staff)->postJson($path, ['reason' => 'Test reset request'])->assertForbidden();
    $this->actingAs($owner)->post($path, ['reason' => 'Test reset request'])->assertRedirect();
    Queue::assertPushed(SendStaffPasswordReset::class);
    Notification::assertNothingSent();
    expect($staff->fresh()->password)->toBe($old)->and($target->fresh()->status)->toBe('active');
    $job = Queue::pushed(SendStaffPasswordReset::class)->sole();
    app()->call([$job, 'handle']);
    Notification::assertSentTo($staff, ResetPassword::class);
    expect($staff->fresh()->password)->toBe($old);
});

it('denies protected, foreign and self account requests and rechecks the sender when a queued reset executes', function (): void {
    $this->withoutVite();
    Queue::fake();
    Notification::fake();
    $owner = User::factory()->create();
    $officer = User::factory()->create();
    $staff = User::factory()->create();
    $provision = app(OrganizationProvisioning::class);
    $org = $provision->bootstrap($owner, 'Reset delegation', 'reset-delegation');
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    $target = $provision->addMember($org, $staff, $staff->name, 'member', $actor);
    $worker = $provision->addMember($org, $officer, $officer->name, 'people_officer', $actor);
    $other = $provision->bootstrap(User::factory()->create(), 'Other reset org', 'other-reset-org');
    $foreign = Membership::query()->where('organization_id', $other->id)->sole();
    $path = '/work/'.$org->slug.'/access/staff-accounts/';
    $payload = ['reason' => 'Synthetic assistance'];
    $this->actingAs($owner)->postJson($path.$actor->id.'/password-reset', $payload)->assertForbidden();
    $this->postJson($path.$foreign->id.'/password-reset', $payload)->assertNotFound();
    $this->actingAs($officer)->postJson($path.$target->id.'/password-reset', $payload)->assertForbidden();
    $role = Role::query()->where('organization_id', $org->id)->where('code', 'people_officer')->sole();
    $permissions = Permission::query()->where('organization_id', $org->id)->whereIn('code', ['access.staff_security.view', 'access.staff_security.request_reset'])->pluck('id');
    foreach ($permissions as $id) {
        $role->permissions()->attach([$id => ['organization_id' => $org->id]]);
    }
    $this->post($path.$target->id.'/password-reset', $payload)->assertRedirect();
    $role->permissions()->detach($permissions);
    $job = Queue::pushed(SendStaffPasswordReset::class)->sole();
    app()->call([$job, 'handle']);
    Notification::assertNothingSent();
    $this->assertDatabaseHas('audit_events', ['organization_id' => $org->id, 'entity' => 'membership', 'record_id' => $target->id, 'action' => 'member.password_reset_requested']);
    $this->assertDatabaseMissing('audit_events', ['organization_id' => $org->id, 'entity' => 'membership', 'record_id' => $target->id, 'action' => 'member.password_reset_sent']);
});
