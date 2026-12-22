<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Sales\ClientAccounts;
use App\Contracts\Sales\ClientContacts;
use App\Contracts\Support\ClientSupport;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Portal\Actions\GrantPortalAccess;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(TestCase::class, RefreshDatabase::class);

it('keeps Portal grants and Support requests scoped to the project', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Delivery Studio', 'delivery-studio');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    actingAs($user);
    $base = '/work/delivery-studio';
    post($base.'/sales/accounts', ['name' => 'Client', 'kind' => 'client', 'status' => 'active'])->assertRedirect()->assertSessionHasNoErrors();
    $account = array_key_first(app(ClientAccounts::class)->names($org->id));
    post($base.'/delivery/desk/projects', ['name' => 'Pilot', 'account_id' => $account, 'manager_id' => $owner->id, 'stage' => 'Develop'])->assertRedirect()->assertSessionHasNoErrors();
    $id = app(ClientProjects::class)->projects($org->id)[0]->id;
    $client = User::factory()->create();
    post($base.'/sales/contacts', ['name' => 'Reviewer', 'email' => $client->email, 'account_id' => $account])->assertRedirect()->assertSessionHasNoErrors();
    $contact = app(ClientContacts::class)->contacts($org->id)[0];
    post($base.'/portal/grants', ['user_id' => $client->id, 'contact_id' => $contact->id, 'project_id' => $id])->assertNotFound();
    $grant = app(GrantPortalAccess::class)->handle($org, $owner, [
        'user_id' => $client->id, 'contact_id' => $contact->id, 'project_id' => $id,
        'can_approve' => false, 'expires_at' => null,
    ]);
    expect($grant->can_approve)->toBeFalse();
    $url = "/portal/delivery-studio/projects/$id";
    actingAs($client);
    get('/portal')->assertInertia(fn ($page) => $page->has('projects', 0));
    get($url)->assertForbidden();
    actingAs($user);
    post($base."/delivery/desk/projects/$id/client-access", ['open' => true])->assertRedirect()->assertSessionHasNoErrors();
    actingAs($client);
    $grant->update(['expires_at' => now()->subMinute()]);
    get('/portal')->assertInertia(fn ($page) => $page->has('projects', 0));
    get($url)->assertForbidden();
    $grant->update(['expires_at' => now()->addDay()]);
    get('/portal')->assertInertia(fn ($page) => $page->has('projects', 1)->where('projects.0.canApprove', false));
    // Only the issued document and its allocated share belong in the client preview.
    $scope = ['organization_id' => $org->id, 'account_id' => $account, 'currency' => 'XOF'];
    $entity = DB::table('legal_entities')->where('organization_id', $org->id)->where('is_primary', true)->value('id');
    $billing = $scope + ['legal_entity_id' => $entity, 'project_id' => $id, 'issued_on' => today(), 'due_on' => today()->addDays(10)];
    $invoice = DB::table('invoices')->insertGetId($billing + ['reference' => 'INV-1', 'status' => 'issued']);
    DB::table('invoices')->insert($billing + ['reference' => 'INV-DRAFT', 'status' => 'draft']);
    DB::table('invoice_lines')->insert(['organization_id' => $org->id, 'invoice_id' => $invoice, 'description' => 'Design', 'quantity' => 2, 'unit_price' => 1000, 'tax_rate' => 10]);
    $payment = DB::table('payments')->insertGetId($scope + ['reference' => 'PAY-1', 'paid_on' => today(), 'method' => 'Transfer', 'amount' => 4500]);
    DB::table('allocations')->insert(['organization_id' => $org->id, 'payment_id' => $payment, 'invoice_id' => $invoice, 'amount' => 600]);
    get($url.'?view=invoices&open='.$invoice)->assertInertia(fn ($page) => $page
        ->has('invoices', 1)
        ->where('invoices.0.lines.0.description', 'Design')
        ->where('invoices.0.amount', 2200)
        ->where('invoices.0.balance', 1600)
        ->where('invoices.0.receipts.0.reference', 'PAY-1')
        ->where('invoices.0.receipts.0.amount', 600));
    post($url.'/tickets', ['subject' => 'Handbook', 'details' => 'Translations'])->assertRedirect()->assertSessionHasNoErrors();
    $support = app(ClientSupport::class);
    $ticket = $support->requests($org->id, $id)[0]->id;
    $queue = $base.'/support/tickets/'.$ticket;
    actingAs($user);
    post($queue.'/assign', ['assigned_to' => $owner->id])->assertRedirect()->assertSessionHasNoErrors();
    post($queue.'/replies', ['body' => 'Added'])->assertRedirect()->assertSessionHasNoErrors();
    post($queue.'/status', ['status' => 'resolved'])->assertRedirect()->assertSessionHasNoErrors();
    actingAs($client);
    post($url.'/tickets/'.$ticket.'/replies', ['body' => 'Follow up'])->assertRedirect()->assertSessionHasNoErrors();
    $request = $support->requests($org->id, $id)[0];
    expect($request->ownerMemberId)->toBe($owner->id)->and($request->replies)->toHaveCount(2)->and($request->status)->toBe('Open');
    actingAs($user);
    post($base.'/portal/grants/'.$grant->id.'/revoke')->assertRedirect()->assertSessionHasNoErrors();
    actingAs($client);
    get('/portal')->assertInertia(fn ($page) => $page->has('projects', 0));
    get($url)->assertForbidden();
});
