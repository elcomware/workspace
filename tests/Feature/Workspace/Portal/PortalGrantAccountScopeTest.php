<?php

namespace Tests\Feature\Workspace\Portal;

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Sales\ClientContacts;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Delivery\Actions\CreateProject;
use Modules\Delivery\Actions\UpdateProject;
use Modules\Finance\Models\Invoice;
use Modules\Portal\Actions\GrantPortalAccess;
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
        app(UpdateProject::class)->handle($org, $actor, $project, [
            'name' => $project->name, 'account_id' => $newAccount->id, 'manager_id' => $actor->id, 'ends' => null, 'stage' => 'Discover', 'description' => null,
        ]);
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
        $this->get($preview)->assertOk()->assertInertia(fn (Assert $p) => $p->where('staffPreview.grant', (string) $newGrant->id)->has('invoices', 1));
        $this->actingAs($newUser)->get($client.'?view=invoices')->assertOk()->assertInertia(fn (Assert $p) => $p->has('projects', 1)->where('access.canApprove', false)->where('invoices.0.reference', 'NEW-CLIENT-INVOICE'));
        $this->get('/portal')->assertInertia(fn (Assert $p) => $p->has('projects', 1));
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
        $otherOrg = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Other company', 'other-company');
        $contacts = app(ClientContacts::class);
        $this->assertSame([$oldContact->id => $oldAccount->id], $contacts->accountIdsForContacts($org->id, [$oldContact->id]));
        $this->assertSame([], $contacts->accountIdsForContacts($otherOrg->id, [$oldContact->id]));
        $this->assertSame([], $contacts->accountIdsForContacts($org->id, []));

        $this->assertDatabaseHas('portal_access', ['id' => $oldGrant->id, 'contact_id' => $oldContact->id, 'revoked_at' => null]);
    }
}
