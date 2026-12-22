<?php

namespace Tests\Feature\Auth;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\CreateInvitation;
use Modules\Access\Models\Role;
use Modules\Delivery\Actions\CreateProject;
use Modules\Portal\Models\PortalAccess;
use Modules\Portal\Notifications\SpaceInvitation;
use Modules\Sales\Actions\CreateAccount;
use Modules\Sales\Actions\CreateContact;
use Tests\TestCase;

class InviteOnlyAdmissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['workspace.public_registration' => false, 'workspace.web_organization_creation' => false]);
    }

    public function test_closes_both_registration_endpoints_and_both_prompts(): void
    {
        Notification::fake();
        $this->get('/login')->assertInertia(fn (Assert $page) => $page->component('auth/login')->where('canRegister', false));
        $this->get('/portal')->assertInertia(fn (Assert $page) => $page->component('auth/login')->where('canRegister', false));
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Uninvited Person', 'email' => 'public-signup@example.org',
            'password' => 'a-secure-demo-password', 'password_confirmation' => 'a-secure-demo-password',
        ])->assertNotFound();
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'public-signup@example.org']);
        Notification::assertNothingSent();
    }

    public function test_new_staff_identity_can_set_password_and_verify_before_invitation_redemption(): void
    {
        Notification::fake();
        $founder = User::factory()->create();
        $this->assertSame(0, Artisan::call('workspace:bootstrap-organization', [
            'owner' => $founder->email, 'name' => 'Invite-only Studio', 'slug' => 'invite-only-studio', 'currency' => 'XOF',
        ]));
        $org = Organization::query()->where('slug', 'invite-only-studio')->firstOrFail();
        $owner = Membership::query()->where('organization_id', $org->id)->where('user_id', $founder->id)->firstOrFail();
        $role = Role::query()->where('organization_id', $org->id)->where('code', 'cms_editor')->firstOrFail();
        $result = app(CreateInvitation::class)->handle($org, $owner, [
            'email' => 'invited-staff@example.org', 'role_id' => $role->id, 'expires_days' => 2,
        ]);
        $acceptUrl = '/invitations/'.$result['plainToken'].'/accept';

        $this->assertSame(0, Artisan::call('workspace:provision-identity', ['name' => 'Invited Staff', 'email' => 'Invited-Staff@Example.org']));
        $user = User::query()->where('email', 'invited-staff@example.org')->firstOrFail();
        $this->assertDatabaseMissing('memberships', ['user_id' => $user->id]);
        $this->assertSame(1, Artisan::call('workspace:provision-identity', ['name' => 'Replacement', 'email' => $user->email]));
        $this->assertSame(1, Artisan::call('workspace:bootstrap-organization', [
            'owner' => $user->email, 'name' => 'Unverified Tenant', 'slug' => 'unverified-tenant', 'currency' => 'XOF',
        ]));
        $this->assertDatabaseMissing('organizations', ['slug' => 'unverified-tenant']);
        Notification::assertNothingSent();

        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHasNoErrors();
        $token = Notification::sent($user, ResetPassword::class)->sole()->token;
        $password = 'a-new-invited-password';
        $reset = ['email' => $user->email, 'token' => $token, 'password' => $password, 'password_confirmation' => $password];
        $this->post('/reset-password', ['email' => $founder->email] + $reset)->assertSessionHasErrors('email');
        $this->post('/reset-password', $reset)->assertSessionHasNoErrors();
        $this->post('/reset-password', $reset)->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $user->email, 'password' => $password])->assertRedirect();
        $this->post($acceptUrl)->assertRedirect('/email/verify');
        expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
        $this->post('/email/verification-notification')->assertRedirect();
        Notification::assertSentTo($user, VerifyEmail::class);
        $verify = URL::temporarySignedRoute('verification.verify', now()->addMinute(), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);
        $this->get($verify)->assertRedirect();
        $this->get('/work')->assertInertia(fn (Assert $page) => $page->component('access/organizations')->where('canCreateOrganization', false));
        $this->post('/work/organizations', ['name' => 'Extra', 'currency' => 'XOF'])->assertForbidden();
        $this->post($acceptUrl)->assertRedirect("/work/{$org->slug}/access");
        $this->post($acceptUrl)->assertSessionHasErrors('token');
        $this->assertDatabaseHas('memberships', ['organization_id' => $org->id, 'user_id' => $user->id, 'status' => 'active']);
        $this->actingAs($founder)->get("/work/{$org->slug}/access")->assertOk();
    }

    public function test_new_client_identity_is_limited_to_project_granted_by_authorised_staff(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Private Portal Studio', 'private-portal-studio', 'XOF');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $this->assertSame(0, Artisan::call('workspace:provision-identity', ['name' => 'Invited Client', 'email' => 'invited-client@example.org']));
        $client = User::query()->where('email', 'invited-client@example.org')->firstOrFail();
        $account = app(CreateAccount::class)->handle($org, $actor, [
            'name' => 'Client Account', 'kind' => 'client', 'status' => 'active',
            'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
        ]);
        $contact = app(CreateContact::class)->handle($org, $actor, [
            'account_id' => $account->id, 'name' => 'Invited Client', 'email' => $client->email,
            'phone' => null, 'job_title' => null, 'consented' => true,
        ]);
        $project = app(CreateProject::class)->handle($org, $actor, [
            'account_id' => $account->id, 'contract_id' => null, 'code' => 'PRIVATE-01',
            'name' => 'Private Project', 'manager_id' => $actor->id, 'status' => 'active',
            'starts' => '2026-01-01', 'ends' => null, 'currency' => 'XOF',
        ]);
        $project->forceFill(['client_access' => true])->save();
        $clientUrl = "/portal/{$org->slug}/projects/{$project->id}";
        $grantUrl = "/work/{$org->slug}/portal/grants";
        $grantBody = [
            'project_id' => $project->id, 'contact_id' => $contact->id, 'user_id' => $client->id,
            'can_approve' => false, 'expires_at' => now()->addDay()->toDateTimeString(), 'invite' => true,
        ];

        $this->post('/forgot-password', ['email' => $client->email])->assertSessionHasNoErrors();
        $token = Notification::sent($client, ResetPassword::class)->sole()->token;
        $password = 'a-new-client-password';
        $this->post('/reset-password', ['email' => $client->email, 'token' => $token, 'password' => $password, 'password_confirmation' => $password])
            ->assertSessionHasNoErrors();
        $this->post('/login', ['email' => $client->email, 'password' => $password])->assertRedirect();
        $this->get($clientUrl)->assertRedirect('/email/verify');
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addMinute(), [
            'id' => $client->id, 'hash' => sha1($client->email),
        ]))->assertRedirect();
        $this->get($clientUrl)->assertForbidden();
        $this->post($grantUrl, $grantBody)->assertNotFound();
        $this->post('/work/organizations', ['name' => 'Client Tenant', 'currency' => 'XOF'])->assertForbidden();

        $this->actingAs($owner)->post($grantUrl, $grantBody)->assertRedirect();
        Notification::assertSentTo($client, SpaceInvitation::class);
        $grant = PortalAccess::query()->where('user_id', $client->id)->where('project_id', $project->id)->firstOrFail();
        $this->actingAs($client->refresh())->get($clientUrl)->assertOk();
        $this->get("/work/{$org->slug}/delivery")->assertNotFound();
        $this->assertDatabaseMissing('memberships', ['user_id' => $client->id]);
        $this->actingAs($owner)->post($grantUrl.'/'.$grant->id.'/revoke')->assertRedirect();
        $this->actingAs($client->refresh())->get($clientUrl)->assertForbidden();
    }
}
