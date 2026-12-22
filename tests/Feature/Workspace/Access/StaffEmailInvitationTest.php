<?php

namespace Tests\Feature\Workspace\Access;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\CreateInvitation;
use Modules\Access\Models\Invitation;
use Modules\Access\Models\Role;
use Modules\Access\Notifications\StaffInvitation;
use Tests\TestCase;

class StaffEmailInvitationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_email_a_new_staff_identity_without_exposing_an_account_lookup_or_granting_early(): void
    {
        config(['workspace.public_registration' => false]);
        Notification::fake();
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Staff Mail', 'staff-mail');
        $role = Role::query()->where('organization_id', $org->id)->where('code', 'member')->firstOrFail();
        $path = "/work/{$org->slug}/access/invitations";
        $payload = ['email' => 'New-Staff@Example.org', 'role_id' => $role->id, 'send' => true];

        $this->actingAs($owner)->from("/work/{$org->slug}/access")->post($path, $payload)->assertRedirect();
        $this->assertSame(['type' => 'success', 'message' => 'Invitation queued.'], Inertia::getFlashed()['toast'] ?? null);
        $this->assertNull(Inertia::getFlashed()['invitation_link'] ?? null);
        $recipient = User::query()->where('email', 'new-staff@example.org')->firstOrFail();
        $this->assertFalse($recipient->hasVerifiedEmail());
        $this->assertDatabaseMissing('memberships', ['user_id' => $recipient->id]);
        $first = Notification::sent($recipient, StaffInvitation::class)->sole();
        $firstUrl = $first->toMail($recipient)->actionUrl;
        $this->assertTrue($first->shouldSend($recipient, 'mail'));
        $this->assertFalse($first->shouldSend($owner, 'mail'));
        $this->assertSame('mail', $first->queue);
        $this->assertTrue($first->afterCommit);
        $firstAccept = parse_url($firstUrl, PHP_URL_PATH).'/accept';

        $originalPassword = $recipient->password;
        $this->post($path, $payload)->assertRedirect();
        $this->assertSame(['type' => 'success', 'message' => 'Invitation queued.'], Inertia::getFlashed()['toast']);
        $this->assertSame($originalPassword, $recipient->refresh()->password);
        $latest = Notification::sent($recipient, StaffInvitation::class)->last();
        $this->assertFalse($first->shouldSend($recipient, 'mail'));
        $this->assertTrue($latest->shouldSend($recipient, 'mail'));
        $latestPath = parse_url($latest->toMail($recipient)->actionUrl, PHP_URL_PATH);
        $this->assertIsString($latestPath);
        $accept = $latestPath.'/accept';

        $this->get($latestPath)->assertInertia(
            fn (Assert $page) => $page->component('access/invitation')->where('status', 'invalid')->where('invitation', null)->where('token', ''),
        );
        $this->post($accept)->assertSessionHasErrors('token');
        $this->post('/logout')->assertRedirect();
        $this->post('/forgot-password', ['email' => $recipient->email])->assertSessionHasNoErrors();
        $reset = Notification::sent($recipient, ResetPassword::class)->sole();
        $password = 'test-only-invited-password';
        $this->post('/reset-password', [
            'token' => $reset->token, 'email' => $recipient->email, 'password' => $password, 'password_confirmation' => $password,
        ])->assertSessionHasNoErrors();
        $this->post('/login', ['email' => $recipient->email, 'password' => $password])->assertRedirect();
        $this->post($accept)->assertRedirect('/email/verify');
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addMinute(), [
            'id' => $recipient->id, 'hash' => sha1($recipient->email),
        ]))->assertRedirect();
        $this->post($firstAccept)->assertSessionHasErrors('token');
        $this->post($accept)->assertRedirect("/work/{$org->slug}/access");
        $this->post($accept)->assertSessionHasErrors('token');
        $this->assertDatabaseHas('memberships', ['organization_id' => $org->id, 'user_id' => $recipient->id, 'status' => 'active']);
    }

    public function test_verified_wrong_recipient_cannot_distinguish_staff_invitation_states(): void
    {
        $owner = User::factory()->create();
        $recipient = User::factory()->create();
        $wrong = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Invite Privacy', 'invite-privacy');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $role = Role::query()->where('organization_id', $org->id)->where('code', 'member')->firstOrFail();
        $create = app(CreateInvitation::class);
        $data = ['email' => strtoupper($recipient->email), 'role_id' => $role->id];
        $accepted = $create->handle($org, $actor, $data);
        $accepted['invitation']->forceFill(['accepted_at' => now()])->save();
        $expired = $create->handle($org, $actor, $data);
        $expired['invitation']->forceFill(['expires_at' => now()->subDay()])->save();
        $pending = $create->handle($org, $actor, $data);
        $unknown = str_repeat('a', 64);
        $invalid = [
            'message' => 'This invitation link is invalid.',
            'errors' => ['token' => ['This invitation link is invalid.']],
        ];

        $this->get('/invitations/'.$pending['plainToken'])
            ->assertRedirect('/login')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        $this->actingAs($wrong);
        foreach ([$pending['plainToken'], $accepted['plainToken'], $expired['plainToken'], $unknown] as $token) {
            $this->get('/invitations/'.$token)
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertHeader('Referrer-Policy', 'no-referrer')
                ->assertInertia(fn (Assert $page) => $page->component('access/invitation')
                    ->where('status', 'invalid')->where('token', '')->where('invitation', null));
            $this->postJson('/invitations/'.$token.'/accept')
                ->assertUnprocessable()
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertHeader('Referrer-Policy', 'no-referrer')
                ->assertExactJson($invalid);
        }

        $this->actingAs($recipient);
        $this->postJson('/invitations/'.$accepted['plainToken'].'/accept')
            ->assertUnprocessable()->assertJsonPath('errors.token.0', 'This invitation has already been accepted.');
        $this->postJson('/invitations/'.$expired['plainToken'].'/accept')
            ->assertUnprocessable()->assertJsonPath('errors.token.0', 'This invitation has expired.');
        $this->post('/invitations/'.$pending['plainToken'].'/accept')
            ->assertRedirect("/work/{$org->slug}/access")
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertDatabaseMissing('memberships', ['organization_id' => $org->id, 'user_id' => $wrong->id]);
    }

    public function test_staff_invite_respects_grantor_role_scope_and_current_permission(): void
    {
        Notification::fake();
        $provisioning = app(OrganizationProvisioning::class);
        $owner = User::factory()->create();
        $officer = User::factory()->create();
        $org = $provisioning->bootstrap($owner, 'Scoped Mail', 'scoped-mail');
        $ownerMember = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $officerMember = $provisioning->addMember($org, $officer, $officer->name, 'people_officer', $ownerMember);
        $roles = Role::query()->where('organization_id', $org->id)->pluck('id', 'code');
        $path = "/work/{$org->slug}/access/invitations";

        $this->actingAs($officer)->post($path, ['email' => 'higher@example.org', 'role_id' => $roles['executive_director'], 'send' => true])
            ->assertSessionHasErrors('role_id');
        $this->assertDatabaseMissing('users', ['email' => 'higher@example.org']);
        Notification::assertNothingSent();

        $this->post($path, ['email' => 'ordinary@example.org', 'role_id' => $roles['member'], 'send' => true])->assertRedirect();
        $recipient = User::query()->where('email', 'ordinary@example.org')->firstOrFail();
        $notification = Notification::sent($recipient, StaffInvitation::class)->sole();
        $accept = parse_url($notification->toMail($recipient)->actionUrl, PHP_URL_PATH).'/accept';
        $officerMember->update(['status' => 'suspended']);
        $recipient->markEmailAsVerified();
        $this->assertFalse($notification->shouldSend($recipient, 'mail'));
        $this->actingAs($recipient)->post($accept)->assertSessionHasErrors('token');
        $this->assertDatabaseMissing('memberships', ['user_id' => $recipient->id]);
        $this->assertNull(Invitation::query()->where('email', 'ordinary@example.org')->firstOrFail()->accepted_at);
    }

    public function test_an_invitation_cannot_restore_an_existing_suspended_membership(): void
    {
        Notification::fake();
        $provisioning = app(OrganizationProvisioning::class);
        $owner = User::factory()->create();
        $staff = User::factory()->create();
        $org = $provisioning->bootstrap($owner, 'Suspended Staff', 'suspended-staff');
        $ownerMember = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $staffMember = $provisioning->addMember($org, $staff, $staff->name, 'member', $ownerMember);
        $staffMember->update(['status' => 'suspended']);
        $role = Role::query()->where('organization_id', $org->id)->where('code', 'member')->firstOrFail();
        $path = "/work/{$org->slug}/access/invitations";

        $this->actingAs($owner)->post($path, ['email' => $staff->email, 'role_id' => $role->id, 'send' => true])->assertRedirect();
        $notification = Notification::sent($staff, StaffInvitation::class)->sole();
        $accept = parse_url($notification->toMail($staff)->actionUrl, PHP_URL_PATH).'/accept';
        $this->actingAs($staff)->post($accept)->assertSessionHasErrors('token');
        $this->assertSame('suspended', $staffMember->refresh()->status);
        $this->assertNull(Invitation::query()->where('email', $staff->email)->firstOrFail()->accepted_at);
    }
}
