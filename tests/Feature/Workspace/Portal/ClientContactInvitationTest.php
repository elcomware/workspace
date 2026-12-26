<?php

namespace Tests\Feature\Workspace\Portal;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Delivery\Actions\CreateProject;
use Modules\Portal\Actions\GrantPortalAccess;
use Modules\Portal\Models\PortalAccess;
use Modules\Portal\Models\PortalInvitation;
use Modules\Portal\Notifications\ClientContactInvitation;
use Modules\Sales\Actions\CreateAccount;
use Modules\Sales\Actions\CreateContact;
use Tests\TestCase;

class ClientContactInvitationTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_invite_a_new_client_and_access_begins_only_after_email_bound_acceptance(): void
    {
        config(['workspace.public_registration' => false, 'workspace.web_organization_creation' => false]);
        Notification::fake();
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Client Invitations', 'client-invitations', 'XOF');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $account = app(CreateAccount::class)->handle($org, $actor, [
            'name' => 'Client Account', 'kind' => 'client', 'status' => 'active',
            'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
        ]);
        $contact = app(CreateContact::class)->handle($org, $actor, [
            'account_id' => $account->id, 'name' => 'New Client', 'email' => 'new-portal-contact@example.org',
            'phone' => null, 'job_title' => null, 'consented' => true,
        ]);
        $project = app(CreateProject::class)->handle($org, $actor, [
            'account_id' => $account->id, 'contract_id' => null, 'code' => 'INVITE-PORTAL',
            'name' => 'Invited Project', 'manager_id' => $actor->id, 'status' => 'active',
            'starts' => '2026-01-01', 'ends' => null, 'currency' => 'XOF',
        ]);
        $project->forceFill(['client_access' => true])->save();
        $base = "/work/{$org->slug}/portal";
        $projectUrl = "/portal/{$org->slug}/projects/{$project->id}";
        $body = ['project_id' => $project->id, 'contact_id' => $contact->id, 'can_approve' => false];
        $wrong = User::factory()->create();
        $this->actingAs($wrong)->post($base.'/invitations', $body)->assertNotFound();

        $this->actingAs($owner)->get($base)->assertInertia(fn (Assert $page) => $page->component('portal/index')->missing('users'));
        $this->post($base.'/grants', $body + ['user_id' => $wrong->id])->assertNotFound();
        $this->post($base.'/invitations', $body + ['user_id' => $wrong->id])->assertSessionHasErrors('user_id');
        $foreign = app(BootstrapOrganization::class)->handle($wrong, 'Unrelated Tenant', 'portal-unrelated', 'XOF');
        $foreignActor = Membership::query()->where('organization_id', $foreign->id)->sole();
        $foreignAccount = app(CreateAccount::class)->handle($foreign, $foreignActor, [
            'name' => 'Other Client', 'kind' => 'client', 'status' => 'active',
            'website' => null, 'country' => 'TG', 'owner_id' => $foreignActor->id,
        ]);
        $foreignContact = app(CreateContact::class)->handle($foreign, $foreignActor, [
            'account_id' => $foreignAccount->id, 'name' => 'Other Contact', 'email' => 'foreign-contact@example.org',
            'phone' => null, 'job_title' => null, 'consented' => true,
        ]);
        $this->post($base.'/invitations', ['contact_id' => $foreignContact->id] + $body)->assertSessionHasErrors('contact_id');
        $this->assertDatabaseMissing('users', ['email' => 'foreign-contact@example.org']);
        Notification::assertNothingSent();
        $this->post($base.'/invitations', $body)->assertRedirect()->assertSessionHasNoErrors();

        $client = User::query()->where('email', 'new-portal-contact@example.org')->firstOrFail();
        $invite = PortalInvitation::query()->where('project_id', $project->id)->firstOrFail();
        $registerPath = '/work/'.$org->slug.'/access/client-invitations';
        $this->get($registerPath)->assertOk()->assertInertia(fn (Assert $page) => $page->component('portal/client-invitations')->where('register.rows.0.id', $invite->id)
            ->where('register.rows.0.state', 'pending')->where('register.rows.0.project', 'Invited Project')->where('workspace.navigation.canViewClientInvitations', true)
            ->missing('register.rows.0.token_hash')->missing('register.rows.0.token')->missing('register.rows.0.link'));
        $viewer = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $viewer, $viewer->name, 'people_officer', $actor);
        $this->actingAs($viewer)->get($registerPath)->assertForbidden();
        $this->actingAs($owner);
        $mail = Notification::sent($client, ClientContactInvitation::class)->sole();
        $link = $mail->toMail($client)->actionUrl;
        $this->assertIsString($link);
        $this->assertTrue($mail->shouldSend($client, 'mail'));
        $this->assertFalse($mail->shouldSend($wrong, 'mail'));
        $this->assertDatabaseMissing('portal_access', ['user_id' => $client->id, 'project_id' => $project->id]);

        $linkToken = basename((string) parse_url($link, PHP_URL_PATH));
        $this->actingAs($wrong)->get($link)->assertRedirect('/portal/invitation')
            ->assertSessionHas('portal_pending_invite', hash('sha256', $linkToken));
        $this->get('/portal/invitation')->assertNotFound();
        $this->post('/portal/invitation', ['invitation_id' => $invite->id])->assertNotFound();
        $this->post('/logout')->assertRedirect();

        $this->get($link)->assertRedirect('/portal/invitation');
        $this->get('/portal/invitation')->assertRedirect('/login');
        $this->post('/forgot-password', ['email' => $client->email])->assertSessionHasNoErrors();
        $password = 'test-only-portal-password';
        $token = Notification::sent($client, ResetPassword::class)->sole()->token;
        $this->post('/reset-password', ['email' => $client->email, 'token' => $token, 'password' => $password, 'password_confirmation' => $password])->assertSessionHasNoErrors();
        $this->post('/login', ['email' => $client->email, 'password' => $password])->assertRedirect();
        $this->post('/portal/invitation', ['invitation_id' => $invite->id])->assertRedirect('/email/verify');
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addMinute(), [
            'id' => $client->id, 'hash' => sha1($client->email),
        ]))->assertRedirect();
        $this->get($projectUrl)->assertForbidden();
        $this->get('/portal/invitation')->assertInertia(fn (Assert $page) => $page
            ->component('portal/invitation')->where('invitation.id', $invite->id)->missing('token'));
        $this->post('/portal/invitation', ['invitation_id' => $invite->id + 1])->assertNotFound();
        $this->post('/portal/invitation', ['invitation_id' => $invite->id])->assertRedirect($projectUrl);
        $this->get($projectUrl)->assertOk();
        $this->get($link)->assertRedirect('/portal/invitation');
        $this->post('/portal/invitation', ['invitation_id' => $invite->id])->assertNotFound();
        $this->assertDatabaseMissing('memberships', ['user_id' => $client->id]);
        $this->assertNotNull($invite->refresh()->accepted_at);
        $this->assertFalse($mail->shouldSend($client->refresh(), 'mail'));
        $this->actingAs($owner)->get($registerPath.'?state=accepted')->assertOk()->assertInertia(fn (Assert $page) => $page->has('register.rows', 1)->where('register.rows.0.state', 'accepted'));

        $grant = PortalAccess::query()->where('project_id', $project->id)->where('user_id', $client->id)->sole();
        $this->actingAs($owner)->post($base.'/invitations', $body)->assertSessionHasErrors('contact_id');
        $this->assertSame(1, PortalInvitation::query()->where('project_id', $project->id)->count());
        $this->post($base.'/grants/'.$grant->id.'/revoke')->assertRedirect();

        $this->actingAs($owner)->post($base.'/invitations', $body)->assertRedirect();
        $superseded = PortalInvitation::query()->latest('id')->firstOrFail();
        $supersededMail = Notification::sent($client, ClientContactInvitation::class)->last();
        $this->post($base.'/invitations', $body)->assertRedirect();
        $expired = PortalInvitation::query()->latest('id')->firstOrFail();
        $expiredMail = Notification::sent($client, ClientContactInvitation::class)->last();
        $this->assertNotNull($superseded->refresh()->revoked_at);
        $this->assertFalse($supersededMail->shouldSend($client, 'mail'));
        $expired->update(['expires_at' => now()->subSecond()]);
        $this->get($registerPath.'?state=expired')->assertOk()->assertInertia(fn (Assert $page) => $page->has('register.rows', 1)->where('register.rows.0.state', 'expired'));
        $this->assertFalse($expiredMail->shouldSend($client, 'mail'));
        $this->actingAs($client)->get($expiredMail->toMail($client)->actionUrl)->assertRedirect('/portal/invitation');
        $this->post('/portal/invitation', ['invitation_id' => $expired->id])->assertNotFound();

        $this->actingAs($owner)->post($base.'/invitations', $body)->assertRedirect();
        $revoked = PortalInvitation::query()->latest('id')->firstOrFail();
        $revokedMail = Notification::sent($client, ClientContactInvitation::class)->last();
        $this->post($base.'/invitations/'.$revoked->id.'/revoke')->assertRedirect();
        $this->get($registerPath.'?state=revoked')->assertOk()->assertInertia(fn (Assert $page) => $page->has('register.rows', 3)->where('register.rows.0.state', 'revoked')->where('register.stats.revoked', 3));
        $this->get($registerPath.'?state=expired')->assertOk()->assertInertia(fn (Assert $page) => $page->has('register.rows', 0));
        $this->get($registerPath.'?search=not-a-contact')->assertOk()->assertInertia(fn (Assert $page) => $page->has('register.rows', 0)->where('register.selected', null));
        $this->get($registerPath.'?invitation=999999')->assertNotFound();
        $this->assertFalse($revokedMail->shouldSend($client, 'mail'));
        $this->actingAs($client)->get($revokedMail->toMail($client)->actionUrl)->assertRedirect('/portal/invitation');
        $this->post('/portal/invitation', ['invitation_id' => $revoked->id])->assertNotFound();

        $manager = User::factory()->create();
        $managerMember = app(OrganizationProvisioning::class)->addMember($org, $manager, $manager->name, 'operations_officer', $actor);
        $this->actingAs($manager)->post($base.'/invitations', $body)->assertRedirect();
        $stale = PortalInvitation::query()->latest('id')->firstOrFail();
        $staleMail = Notification::sent($client, ClientContactInvitation::class)->last();
        $managerMember->update(['status' => 'suspended']);
        $this->assertFalse($staleMail->shouldSend($client, 'mail'));
        $this->actingAs($client)->get($staleMail->toMail($client)->actionUrl)->assertRedirect('/portal/invitation');
        $this->post('/portal/invitation', ['invitation_id' => $stale->id])->assertNotFound();

        $this->actingAs($owner)->post($base.'/invitations', $body)->assertRedirect();
        $revokedWithGrant = PortalInvitation::query()->latest('id')->firstOrFail();
        $raceMail = Notification::sent($client, ClientContactInvitation::class)->last();
        $otherContact = app(CreateContact::class)->handle($org, $actor, [
            'account_id' => $account->id, 'name' => 'Alternate Existing Grant Contact', 'email' => $client->email,
            'phone' => null, 'job_title' => null, 'consented' => true,
        ]);
        $differentExpiry = now()->addMonth()->startOfDay();
        // Simulate an independent authorised grant created after the link was issued.
        $raceGrant = app(GrantPortalAccess::class)->handle($org, $actor, [
            'project_id' => $project->id, 'contact_id' => $otherContact->id, 'user_id' => $client->id,
            'can_approve' => true, 'expires_at' => $differentExpiry->toIso8601String(),
        ]);
        $this->assertFalse($raceMail->shouldSend($client, 'mail'));
        $this->actingAs($client)->get($raceMail->toMail($client)->actionUrl)->assertRedirect('/portal/invitation');
        $this->post('/portal/invitation', ['invitation_id' => $revokedWithGrant->id])->assertNotFound();
        $this->assertNull($revokedWithGrant->refresh()->accepted_at);
        $this->assertSame($otherContact->id, $raceGrant->refresh()->contact_id);
        $this->assertTrue($raceGrant->can_approve);
        $this->assertTrue($raceGrant->expires_at->equalTo($differentExpiry));
        $this->actingAs($owner)->post($base.'/grants/'.$raceGrant->id.'/revoke')->assertRedirect();
        $this->assertNotNull($revokedWithGrant->refresh()->revoked_at);
        $this->actingAs($client)->get($projectUrl)->assertForbidden();
    }
}
