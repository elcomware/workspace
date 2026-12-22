<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Media\MediaAssets;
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
    $history = $url.'/tickets/'.$ticket.'/reply-history';
    $ids = [];
    $at = now()->addMinute();
    foreach (range(1, 23) as $number) {
        $ids[] = DB::table('ticket_replies')->insertGetId([
            'organization_id' => $org->id, 'ticket_id' => $ticket, 'author' => 'Support',
            'body' => 'Message '.$number, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }
    $internal = DB::table('ticket_replies')->insertGetId([
        'organization_id' => $org->id, 'ticket_id' => $ticket, 'author' => 'Support',
        'body' => 'Internal-only note', 'internal' => true, 'created_at' => $at, 'updated_at' => $at,
    ]);
    $media = Mockery::mock(MediaAssets::class);
    $media->shouldReceive('availableForClient')->with($org->id, $id, 910)->andReturnTrue();
    $media->shouldReceive('availableForClient')->with($org->id, $id, 911)->andReturnFalse();
    $media->shouldReceive('download')->with($org->id, 910)->once()->andReturn(response('synthetic approved attachment'));
    app()->instance(MediaAssets::class, $media);
    DB::table('ticket_replies')->where('id', $ids[0])->update(['attachments' => json_encode([
        ['asset' => 910, 'title' => 'Approved', 'url' => 'https://staff-only.example.test/asset'],
        ['asset' => 911, 'title' => 'Unavailable', 'url' => 'https://staff-only.example.test/hidden'],
    ])]);
    DB::table('ticket_replies')->where('id', $internal)->update(['attachments' => json_encode([
        ['asset' => 912, 'title' => 'Internal', 'url' => 'https://staff-only.example.test/internal'],
    ])]);
    get($history.'?before='.$ids[3])->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonCount(5, 'replies')->assertJsonPath('replies.2.id', (string) $ids[0])
        ->assertJsonPath('olderBefore', null)->assertJsonMissingPath('replies.0.memberId')
        ->assertJsonMissingPath('replies.0.internal')->assertJsonCount(1, 'replies.2.files')
        ->assertJsonPath('replies.2.files.0.url', $url.'/tickets/'.$ticket.'/assets/910');
    get($url.'/tickets/'.$ticket.'/assets/910')->assertOk()->assertSeeText('synthetic approved attachment');
    get($url.'/tickets/'.$ticket.'/assets/911')->assertNotFound();
    get($url.'/tickets/'.$ticket.'/assets/912')->assertNotFound();
    get($history.'?before='.$internal)->assertNotFound();
    get($history.'?before=9223372036854775808')->assertUnprocessable();
    get($url.'/tickets/9223372036854775808/reply-history?before='.$ids[3])->assertNotFound();
    get('/portal/'.$org->slug.'/projects/9223372036854775808/tickets/'.$ticket.'/reply-history?before='.$ids[3])->assertNotFound();
    get($url.'/tickets/'.$ticket.'/assets/9223372036854775808')->assertNotFound();
    get($url.'?view=support&open='.$ticket)->assertInertia(fn ($page) => $page
        ->has('tickets.0.replies', 20)->where('tickets.0.olderBefore', (string) $ids[3]));
    get($url)->assertInertia(fn ($page) => $page->has('tickets.0.replies', 0));
    $otherClient = User::factory()->create();
    actingAs($user);
    post($base.'/sales/contacts', ['name' => 'Other reviewer', 'email' => $otherClient->email, 'account_id' => $account])->assertRedirect()->assertSessionHasNoErrors();
    $otherContact = collect(app(ClientContacts::class)->contacts($org->id))->firstWhere('id', '!=', $contact->id);
    app(GrantPortalAccess::class)->handle($org, $owner, [
        'user_id' => $otherClient->id, 'contact_id' => $otherContact->id, 'project_id' => $id,
        'can_approve' => false, 'expires_at' => null,
    ]);
    actingAs($otherClient);
    get($history.'?before='.$ids[3])->assertNotFound();
    get($url.'/tickets/'.$ticket.'/assets/910')->assertNotFound();
    actingAs($user);
    post($base.'/portal/grants/'.$grant->id.'/revoke')->assertRedirect()->assertSessionHasNoErrors();
    actingAs($client);
    get('/portal')->assertInertia(fn ($page) => $page->has('projects', 0));
    get($url)->assertForbidden();
    get($history.'?before='.$ids[3])->assertForbidden();
});
