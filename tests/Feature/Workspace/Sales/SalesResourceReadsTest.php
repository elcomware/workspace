<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Sales\Actions\CaptureEnquiry;
use Modules\Sales\Actions\ConvertEnquiryToOpportunity;
use Modules\Sales\Actions\CreateAccount;
use Modules\Sales\Actions\CreateContact;
use Modules\Sales\Actions\CreateProposal;

it('separates contact directory, account details, pipeline and proposals and hides ungranted source records', function (): void {
    $this->withoutVite();
    $provision = app(OrganizationProvisioning::class);
    $owner = User::factory()->create();
    $org = $provision->bootstrap($owner, 'Sales scope review', 'sales-read-scope');
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    $account = app(CreateAccount::class)->handle($org, $actor, ['name' => 'Synthetic directory account', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id]);
    $contact = app(CreateContact::class)->handle($org, $actor, ['account_id' => $account->id, 'name' => 'Synthetic directory contact', 'email' => 'directory-review@example.test', 'phone' => null, 'job_title' => null, 'consented' => true]);
    $secret = 'SYNTHETIC PRIVATE BRIEF DO NOT EXPOSE';
    $lead = app(CaptureEnquiry::class)->handle($org, $actor, ['site_id' => null, 'contact_id' => $contact->id, 'campaign_id' => null, 'sender' => 'Synthetic directory contact', 'email' => $contact->email, 'needs' => $secret, 'answers' => []]);
    $permissions = Permission::query()->where('organization_id', $org->id)->whereIn('code', ['sales.contacts.view', 'sales.accounts.view', 'sales.pipeline.view', 'sales.proposals.view'])->get()->keyBy('code');
    $role = Role::create(['organization_id' => $org->id, 'code' => 'contacts_reader', 'title' => 'Contacts reader']);
    $role->permissions()->attach([$permissions['sales.contacts.view']->id => ['organization_id' => $org->id]]);
    $reader = User::factory()->create();
    $provision->addMember($org, $reader, $reader->name, 'contacts_reader', $actor);
    $path = '/work/'.$org->slug.'/sales';
    $this->actingAs($reader)->get($path)->assertForbidden();
    $this->get($path.'?view=proposals')->assertForbidden();
    $this->get($path.'?view=contacts&open=e'.$lead->id)->assertForbidden();
    $this->get($path.'?view=contacts')->assertOk()->assertInertia(fn (Assert $p) => $p->where('contactPage.ids', ['c'.$contact->id])->has('leads', 0)->has('quotes', 0)->has('accounts', 0)->where('workspace.navigation.canViewSalesContacts', true)->where('workspace.navigation.canViewSalesPipeline', false))->assertDontSee($secret);
    $this->getJson($path.'/directory/profile/e'.$lead->id)->assertForbidden();
    $this->getJson($path.'/directory/profile/c'.$contact->id)->assertOk()->assertJsonPath('contact.id', $contact->id)->assertJsonPath('account', null)->assertJsonPath('canViewEnquiries', false)->assertJsonCount(0, 'contact_enquiries')->assertDontSee($secret);
    $this->getJson($path.'/directory/accounts')->assertForbidden();
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('overview.pipeline.openLeads.total', 0)->where('overview.pipeline.proposalsAwaitingDecision.total', 0));
    $role->permissions()->attach([$permissions['sales.accounts.view']->id => ['organization_id' => $org->id]]);
    $this->getJson($path.'/directory/accounts')->assertOk()->assertJsonPath('accounts.0.id', $account->id);
    $this->getJson($path.'/directory/profile/a'.$account->id)->assertOk()->assertJsonPath('account.id', $account->id)->assertJsonCount(0, 'enquiries')->assertDontSee($secret);
    $role->permissions()->attach([$permissions['sales.pipeline.view']->id => ['organization_id' => $org->id]]);
    $this->get($path)->assertOk()->assertInertia(fn (Assert $p) => $p->has('leads', 1)->has('quotes', 0)->where('workspace.navigation.canViewSalesPipeline', true));
    $this->getJson($path.'/directory/profile/e'.$lead->id)->assertOk()->assertJsonPath('lead.summary', $secret);
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('overview.pipeline.openLeads.count', 1));
    $role->permissions()->detach($permissions['sales.pipeline.view']->id);
    $this->get($path)->assertForbidden();
    $this->getJson($path.'/directory/profile/e'.$lead->id)->assertForbidden();

    $opportunity = app(ConvertEnquiryToOpportunity::class)->handle($org, $actor, $lead, [
        'account_id' => $account->id, 'account_name' => $account->name, 'stage_id' => null, 'owner_id' => $actor->id,
        'title' => 'Synthetic proposal opportunity', 'outputs' => null, 'forecast' => '10000', 'currency' => 'XOF', 'expected_close' => null,
    ]);
    $proposal = app(CreateProposal::class)->handle($org, $actor, $opportunity, [
        'reference' => 'SYN-READ-01', 'currency' => 'XOF', 'status' => 'draft', 'expires_on' => now()->addDays(10)->toDateString(),
        'terms' => 'Synthetic public proposal terms', 'title' => 'Synthetic published scope', 'lines' => [
            ['offer_id' => null, 'description' => 'Proposed service', 'quantity' => '1', 'unit_price' => '10000', 'tax_rate' => '0'],
        ],
    ]);
    $role->permissions()->sync([$permissions['sales.proposals.view']->id => ['organization_id' => $org->id]]);
    $this->get($path)->assertForbidden();
    $this->get($path.'?view=contacts')->assertForbidden();
    $this->get($path.'?view=proposals&open=p'.$proposal->id)->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('quotes.0.id', 'p'.$proposal->id)->where('leads.0.objective', '')->where('leads.0.contact', '')
        ->has('leads.0.activities', 0)->has('leads.0.answers', 0)->has('contacts', 0)->has('accounts', 0))->assertDontSee($secret);
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('overview.pipeline.openLeads.total', 0)->where('overview.pipeline.proposalsAwaitingDecision.total', 1));
});
