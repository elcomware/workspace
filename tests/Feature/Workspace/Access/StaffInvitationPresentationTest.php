<?php

namespace Tests\Feature\Workspace\Access;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\CreateInvitation;
use Modules\Access\Models\Role;
use Tests\TestCase;

final class StaffInvitationPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_a_current_invitation_for_the_verified_recipient_can_expose_actionable_details(): void
    {
        $owner = User::factory()->create();
        $recipient = User::factory()->create();
        $wrong = User::factory()->create();
        $unverified = User::factory()->unverified()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'QA Staff Invitation', 'qa-staff-presentation');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $role = Role::query()->where('organization_id', $org->id)->where('code', 'member')->firstOrFail();
        $create = app(CreateInvitation::class);
        $recipientData = ['email' => $recipient->email, 'role_id' => $role->id];

        $expired = $create->handle($org, $actor, $recipientData);
        $expired['invitation']->update(['expires_at' => now()->subMinute()]);
        $used = $create->handle($org, $actor, $recipientData);
        $used['invitation']->update(['accepted_at' => now()->subMinute()]);
        $valid = $create->handle($org, $actor, $recipientData);
        $verifyFirst = $create->handle($org, $actor, ['email' => $unverified->email, 'role_id' => $role->id]);

        $this->actingAs($recipient)
            ->get('/invitations/'.$valid['plainToken'])
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page->component('access/invitation')
                ->where('status', 'valid')
                ->where('token', $valid['plainToken'])
                ->where('emailMatches', true)
                ->where('invitation.organization_name', $org->name)
                ->where('invitation.role_title', $role->title)
                ->where('invitation.email', $recipient->email)
                ->where('invitation.expires_at', $valid['invitation']->refresh()->expires_at->toISOString()));

        foreach (['expired' => $expired, 'accepted' => $used] as $status => $terminal) {
            $this->get('/invitations/'.$terminal['plainToken'])
                ->assertOk()
                ->assertHeader('Referrer-Policy', 'no-referrer')
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertInertia(fn (Assert $page) => $page->component('access/invitation')
                    ->where('status', $status)
                    ->where('token', '')
                    ->where('invitation', null)
                    ->where('emailMatches', false));
        }

        $this->actingAs($wrong);
        foreach ([$valid['plainToken'], $expired['plainToken'], $used['plainToken'], 'syntheticUnknown'] as $token) {
            $this->get('/invitations/'.$token)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('access/invitation')
                    ->where('status', 'invalid')
                    ->where('token', '')
                    ->where('invitation', null)
                    ->where('emailMatches', false));
        }

        $this->actingAs($unverified)->get('/invitations/'.$verifyFirst['plainToken'])->assertRedirect('/email/verify');
        $this->assertDatabaseMissing('memberships', ['organization_id' => $org->id, 'user_id' => $recipient->id]);
    }
}
