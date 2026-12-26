<?php

namespace Tests\Feature\Workspace\Portal;

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Sales\ClientContacts;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Delivery\Actions\CreateProject;
use Modules\Finance\Models\Invoice;
use Modules\Portal\Actions\GrantPortalAccess;
use Modules\Portal\Models\PortalInvitation;
use Modules\Portal\Notifications\ClientContactInvitation;
use Modules\Portal\Services\ClientDocumentProjectScopes;
use Modules\Sales\Actions\CreateAccount;
use Modules\Sales\Actions\CreateContact;
use Tests\TestCase;

final class PortalGrantAccountScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_client_grant_cannot_follow_a_project_to_a_different_account(): void
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Account scope', 'account-scope');
        $actor = Membership::query()->where('organization_id', $org->id)->sole();
        $oldUser = User::factory()->create();
        $newUser = User::factory()->create();
        $oldAccount = app(CreateAccount::class)->handle($org, $actor, ['name' => 'Old client', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id]);
        $newAccount = app(CreateAccount::class)->handle($org, $actor, ['name' => 'New client', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id]);
        $oldContact = app(CreateContact::class)->handle($org, $actor, ['account_id' => $oldAccount->id, 'name' => 'Old contact', 'email' => $oldUser->email, 'phone' => null, 'job_title' => null, 'consented' => true]);
        $newContact = app(CreateContact::class)->handle($org, $actor, ['account_id' => $newAccount->id, 'name' => 'New contact', 'email' => $newUser->email, 'phone' => null, 'job_title' => null, 'consented' => true]);
        $project = app(CreateProject::class)->handle($org, $actor, [
            'account_id' => $oldAccount->id, 'contract_id' => null, 'code' => 'SCOPE-01', 'name' => 'Scope project', 'manager_id' => $actor->id,
            'status' => 'active', 'starts' => today()->toDateString(), 'ends' => null, 'currency' => 'XOF',
        ]);
        $project->forceFill(['client_access' => true])->save();
        $oldGrant = app(GrantPortalAccess::class)->handle($org, $actor, [
            'project_id' => $project->id, 'contact_id' => $oldContact->id, 'user_id' => $oldUser->id, 'can_approve' => true, 'expires_at' => null,
        ]);
        $client = "/portal/{$org->slug}/projects/{$project->id}";
        $preview = "/work/{$org->slug}/portal/preview/{$project->id}";
        $this->actingAs($oldUser)->get($client)->assertOk();
        $this->get('/portal')->assertInertia(fn (Assert $p) => $p->has('projects', 1));

        $project->forceFill(['client_access' => false])->save();
        // Synthetic imported legacy mismatch: current account transfer now refuses this.
        DB::table('projects')->where('organization_id', $org->id)->where('id', $project->id)->update(['account_id' => $newAccount->id]);
        $project->refresh()->forceFill(['client_access' => true])->save();
        $invoice = Invoice::create([
            'organization_id' => $org->id, 'account_id' => $newAccount->id, 'project_id' => $project->id,
            'reference' => 'NEW-CLIENT-INVOICE', 'issued_on' => today(), 'due_on' => today()->addMonth(), 'currency' => 'XOF', 'status' => 'issued',
        ]);
        $invoice->lines()->create(['organization_id' => $org->id, 'description' => 'New client line', 'quantity' => 1, 'unit_price' => 100, 'tax_rate' => 0]);
        $newGrant = app(GrantPortalAccess::class)->handle($org, $actor, [
            'project_id' => $project->id, 'contact_id' => $newContact->id, 'user_id' => $newUser->id, 'can_approve' => false, 'expires_at' => null,
        ]);

        $this->actingAs($oldUser)->get($client.'?view=invoices')->assertForbidden()->assertDontSee('NEW-CLIENT-INVOICE');
        $this->get('/portal')->assertInertia(fn (Assert $p) => $p->has('projects', 0))->assertDontSee('New client');
        $this->post($client.'/messages', ['body' => 'Disallowed'])->assertForbidden();
        $this->post($client.'/versions/1/decide', ['decision' => 'approved'])->assertForbidden();
        $this->get($client.'/branding/logo')->assertForbidden();

        $this->actingAs($owner)->get($preview.'?grant='.$oldGrant->id)->assertOk()->assertInertia(fn (Assert $p) => $p->component('portal/no-preview'))->assertDontSee('NEW-CLIENT-INVOICE');
        $this->get($preview.'/branding/logo?grant='.$oldGrant->id)->assertNotFound();
        $this->get($preview)->assertOk()->assertInertia(fn (Assert $p) => $p->component('portal/no-preview'))->assertDontSee('NEW-CLIENT-INVOICE');
        $this->get($preview.'?grant='.$newGrant->id)->assertOk()->assertInertia(fn (Assert $p) => $p->component('portal/no-preview'))->assertDontSee('NEW-CLIENT-INVOICE');
        $this->get($preview.'/branding/logo?grant='.$newGrant->id)->assertNotFound();
        $this->actingAs($newUser)->get($client.'?view=invoices')->assertForbidden()->assertDontSee('NEW-CLIENT-INVOICE');
        expect(app(ClientDocumentProjectScopes::class)->forUser($oldUser))->toBe([])->and(app(ClientDocumentProjectScopes::class)->forUser($newUser))->toBe([]);
        $this->post($client.'/messages', ['body' => 'Disallowed current contact'])->assertForbidden();
        $this->get('/portal')->assertInertia(fn (Assert $p) => $p->has('projects', 0));
        $stillShared = app(CreateProject::class)->handle($org, $actor, [
            'account_id' => $oldAccount->id, 'contract_id' => null, 'code' => 'SCOPE-02', 'name' => 'Still shared', 'manager_id' => $actor->id,
            'status' => 'active', 'starts' => today()->toDateString(), 'ends' => null, 'currency' => 'XOF',
        ]);
        $stillShared->forceFill(['client_access' => true])->save();
        app(GrantPortalAccess::class)->handle($org, $actor, [
            'project_id' => $stillShared->id, 'contact_id' => $oldContact->id, 'user_id' => $oldUser->id, 'can_approve' => true, 'expires_at' => null,
        ]);
        $this->actingAs($oldUser)->get("/portal/{$org->slug}/projects/{$stillShared->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('projects', 1)->where('projects.0.id', (string) $stillShared->id)->where('access.canApprove', true))->assertDontSee('NEW-CLIENT-INVOICE');
        $this->get('/portal')->assertInertia(fn (Assert $p) => $p->has('projects', 1)->where('projects.0.id', (string) $stillShared->id));
        $noisy = app(CreateProject::class)->handle($org, $actor, [
            'account_id' => $oldAccount->id, 'contract_id' => null, 'code' => 'SCOPE-03', 'name' => 'Noisy sibling', 'manager_id' => $actor->id,
            'status' => 'active', 'starts' => today()->toDateString(), 'ends' => null, 'currency' => 'XOF',
        ]);
        $noisy->forceFill(['client_access' => true])->save();
        app(GrantPortalAccess::class)->handle($org, $actor, [
            'project_id' => $noisy->id, 'contact_id' => $oldContact->id, 'user_id' => $oldUser->id, 'can_approve' => false, 'expires_at' => null,
        ]);
        $historicalInvitations = [];
        for ($i = 0; $i < 64; $i++) {
            $historicalInvitations[] = [
                'organization_id' => $org->id, 'project_id' => $noisy->id, 'contact_id' => $oldContact->id,
                'user_id' => $oldUser->id, 'invited_by' => $actor->id, 'email' => $oldUser->email,
                'token_hash' => hash('sha256', 'synthetic retained invitation '.$i),
                'can_approve' => false, 'expires_at' => now()->subDay(), 'revoked_at' => now(),
            ];
        }
        DB::table('portal_invitations')->insert($historicalInvitations);
        // Cross the former 64-row boundary through the normal invitation and acceptance workflow.
        Notification::fake();
        $sameUser = User::factory()->create();
        $sameContact = app(CreateContact::class)->handle($org, $actor, ['account_id' => $oldAccount->id, 'name' => 'Same account contact', 'email' => $sameUser->email, 'phone' => null, 'job_title' => null, 'consented' => true]);
        $this->actingAs($owner)->post("/work/{$org->slug}/portal/invitations", [
            'project_id' => $noisy->id, 'contact_id' => $sameContact->id, 'can_approve' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $invitation = PortalInvitation::query()->where('project_id', $noisy->id)->where('contact_id', $sameContact->id)->sole();
        $this->assertSame(65, PortalInvitation::query()->where('project_id', $noisy->id)->count());
        $mail = Notification::sent($sameUser, ClientContactInvitation::class)->sole();
        $this->assertTrue($mail->shouldSend($sameUser, 'mail'));
        $this->actingAs($sameUser)->get($mail->toMail($sameUser)->actionUrl)->assertRedirect('/portal/invitation');
        $this->get('/portal/invitation')->assertOk();
        $this->post('/portal/invitation', ['invitation_id' => $invitation->id])->assertRedirect("/portal/{$org->slug}/projects/{$noisy->id}");
        $this->get("/portal/{$org->slug}/projects/{$noisy->id}")->assertOk();
        $this->assertNotNull($invitation->refresh()->accepted_at);
        $this->actingAs($owner)->get("/work/{$org->slug}/portal/preview/{$noisy->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('portal/project'));
        $this->actingAs($oldUser);
        for ($i = 0; $i < 129; $i++) {
            $staleProject = app(CreateProject::class)->handle($org, $actor, [
                'account_id' => $oldAccount->id, 'contract_id' => null, 'code' => 'STALE-'.$i, 'name' => 'Stale '.$i, 'manager_id' => $actor->id,
                'status' => 'active', 'starts' => today()->toDateString(), 'ends' => null, 'currency' => 'XOF',
            ]);
            $staleProject->forceFill(['client_access' => true])->save();
            DB::table('portal_access')->insert([
                'organization_id' => $org->id, 'project_id' => $staleProject->id, 'contact_id' => $oldContact->id,
                'user_id' => $oldUser->id, 'can_approve' => false, 'expires_at' => now()->subDay(),
            ]);
        }

        $cleanClient = "/portal/{$org->slug}/projects/{$stillShared->id}";
        $cleanPreview = "/work/{$org->slug}/portal/preview/{$stillShared->id}";
        $this->get($cleanClient)->assertOk()->assertInertia(fn (Assert $p) => $p->has('projects', 2)->where('projects.0.id', (string) $stillShared->id)->where('projects.1.id', (string) $noisy->id));
        $this->get('/portal')->assertInertia(fn (Assert $p) => $p->has('projects', 2)->where('projects.0.id', (string) $noisy->id)->where('projects.1.id', (string) $stillShared->id));
        $this->get("/portal/{$org->slug}/projects/{$noisy->id}")->assertOk();

        // The high-history project remains available at and beyond the former cap,
        // but a late foreign contact still quarantines only that project.
        $lateForeignInvitation = $historicalInvitations[0];
        $lateForeignInvitation['contact_id'] = $newContact->id;
        $lateForeignInvitation['user_id'] = $newUser->id;
        $lateForeignInvitation['email'] = $newUser->email;
        $lateForeignInvitation['token_hash'] = hash('sha256', 'synthetic late foreign invitation');
        DB::table('portal_invitations')->insert($lateForeignInvitation);
        $this->get("/portal/{$org->slug}/projects/{$noisy->id}")->assertForbidden();
        $this->get($cleanClient)->assertOk()->assertInertia(fn (Assert $p) => $p->has('projects', 1)->where('projects.0.id', (string) $stillShared->id));
        $this->get('/portal')->assertInertia(fn (Assert $p) => $p->has('projects', 1)->where('projects.0.id', (string) $stillShared->id));
        $this->actingAs($owner)->get($cleanPreview)->assertOk()->assertInertia(fn (Assert $p) => $p->component('portal/project')->has('projects', 1)->where('projects.0.id', (string) $stillShared->id));
        $this->get("/work/{$org->slug}/portal/preview/{$noisy->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('portal/no-preview'));
        $this->actingAs($oldUser);

        $otherOrg = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Other company', 'other-company');
        $contacts = app(ClientContacts::class);
        $this->assertSame([$oldContact->id => $oldAccount->id], $contacts->accountIdsForContacts($org->id, [$oldContact->id]));
        $this->assertSame([], $contacts->accountIdsForContacts($otherOrg->id, [$oldContact->id]));
        $this->assertSame([], $contacts->accountIdsForContacts($org->id, []));

        $this->assertDatabaseHas('portal_access', ['id' => $oldGrant->id, 'contact_id' => $oldContact->id, 'revoked_at' => null]);

        // An expired/revoked invitation alone is also historical evidence
        // even when only the current account has a corresponding grant.
        DB::table('portal_invitations')->insert([
            'organization_id' => $org->id, 'project_id' => $stillShared->id, 'contact_id' => $newContact->id,
            'user_id' => $newUser->id, 'invited_by' => $actor->id, 'email' => $newUser->email,
            'token_hash' => hash('sha256', 'synthetic foreign account history'),
            'can_approve' => false, 'expires_at' => now()->subDay(), 'revoked_at' => now(),
        ]);
        $this->get("/portal/{$org->slug}/projects/{$stillShared->id}")->assertForbidden()->assertDontSee('Still shared');
        $this->get('/portal')->assertInertia(fn (Assert $p) => $p->has('projects', 0));
        $this->assertDatabaseHas('portal_access', ['id' => $newGrant->id, 'revoked_at' => null]);
    }
}
