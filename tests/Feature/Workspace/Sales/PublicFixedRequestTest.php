<?php

use App\Contracts\Access\LegalEntities;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SaveOfferEntry;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\Enquiry;
use Modules\Sales\Models\SalesOrder;

function publicFixedFixture(bool $approve = true): array
{
    $user = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($user, 'Fixed request test', 'fixed-request-test', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    $offer = app(SaveOfferEntry::class)->handle($org, $actor, null, [
        'service' => 'technology', 'price' => 9999,
        'en' => ['title' => 'Actual published service', 'summary' => 'Reviewed package'],
        'fr' => ['title' => 'Service publié', 'summary' => 'Forfait vérifié'],
    ], 'publish');
    $terms = [
        'mode' => 'fixed_request', 'fulfilment' => 'service',
        'seller_id' => app(LegalEntities::class)->primary($org->id)?->id,
        'currency' => 'XOF', 'minor_units' => 0, 'net' => '1000',
        'tax_rate' => '12.5', 'tax_policy' => 'Synthetic review only',
        'terms_version' => 'tested-v1', 'terms_en' => 'Reviewed English terms',
        'terms_fr' => 'Conditions françaises vérifiées', 'scope_en' => 'English scope',
        'scope_fr' => 'Périmètre français', 'effective_from' => '2026-01-01', 'effective_to' => '2026-12-31',
    ];
    $draft = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, $terms, null);
    if ($approve) {
        app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $draft->id);
    }
    config(['app.public_site_organization' => $org->slug, 'app.url' => 'https://fixed.example.test', 'inertia.ssr.enabled' => false]);

    return [$org, $actor, $offer, str_replace('_', '-', $offer->code)];
}

it('shows only the exact current approved fixed service request with no private policy identifiers', function () {
    $this->travelTo(now()->setDate(2026, 6, 1));
    $this->withoutVite();
    [$org, $actor, $offer, $code] = publicFixedFixture();
    $this->get('/en/offers/'.$code.'/')->assertOk()->assertInertia(fn ($page) => $page->component('site/offer')
        ->where('fixedRequest.total', '1125.0000')->where('fixedRequest.currency', 'XOF')->missing('fixedRequest.id'));
    $this->get('/fr/offers/'.$code.'/request/')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('noindex', false)->assertInertia(fn ($page) => $page->component('site/offer-request')
        ->where('fixedRequest.scope', 'Périmètre français')->where('fixedRequest.terms', 'Conditions françaises vérifiées')
        ->where('fixedRequest.net', '1000.0000')->where('fixedRequest.tax', '125.0000')
        ->where('fixedRequest.total', '1125.0000')->where('fixedRequest.terms_version', 'tested-v1')
        ->where('fixedRequest.minor_units', 0)->missing('fixedRequest.sellerId')->missing('fixedRequest.publicationHash'));
    $this->get('/en/offers/'.strtoupper($code).'/request/')->assertNotFound();
    $this->travelTo(now()->setDate(2027, 1, 1));
    $this->get('/en/offers/'.$code.'/request/')->assertNotFound();
    $this->get('/en/offers/'.$code.'/')->assertOk()->assertInertia(fn ($page) => $page->where('fixedRequest', null));
});

it('records one immutable reviewed request and replays it after publication changes without creating any order or user', function () {
    $this->travelTo(now()->setDate(2026, 6, 1));
    $this->withoutVite();
    [$org, $actor, $offer, $code] = publicFixedFixture();
    $path = '/en/offers/'.$code.'/request';
    $response = $this->get($path.'/')->assertOk();
    $version = data_get($response->viewData('page'), 'props.fixedRequest.version');
    expect($version)->toBeString()->toHaveLength(64);
    $body = ['id' => (string) Str::uuid(), 'version' => $version, 'name' => 'Synthetic guest', 'contact' => 'guest@example.test',
        'organisation' => 'Synthetic company', 'objective' => 'Please review this request.', 'reviewed' => true,
        'total' => '1', 'currency' => 'EUR', 'seller_id' => 99999];
    $users = User::query()->count();
    $members = Membership::query()->count();
    $this->postJson($path, $body)->assertCreated()->assertExactJson(['received' => true]);
    $record = Enquiry::query()->where('organization_id', $org->id)->sole();
    $snapshot = DB::table('enquiry_fixed_requests')->where('organization_id', $org->id)->where('enquiry_id', $record->id)->sole();
    $frozen = json_decode($snapshot->snapshot, true, flags: JSON_THROW_ON_ERROR);
    expect($frozen['total'])->toBe('1125.0000')->and($frozen['currency'])->toBe('XOF')
        ->and($frozen['terms_en'])->toBe('Reviewed English terms')->and($frozen['scope_fr'])->toBe('Périmètre français')
        ->and($record->status)->toBe('new')->and($record->contact_id)->toBeNull()
        ->and($record->brief['service'])->toBe('technology')
        ->and(SalesOrder::query()->where('organization_id', $org->id)->count())->toBe(0)
        ->and(User::query()->count())->toBe($users)->and(Membership::query()->count())->toBe($members)
        ->and(DB::table('commerce_buyer_claims')->where('organization_id', $org->id)->count())->toBe(0)
        ->and(DB::table('commerce_buyer_bindings')->where('organization_id', $org->id)->count())->toBe(0);
    app(SaveOfferEntry::class)->handle($org, $actor, $offer, $offer->published_content ?? [], 'publish');
    $this->postJson($path, $body)->assertCreated()->assertExactJson(['received' => true]);
    $this->postJson($path, [...$body, 'name' => 'Changed guest'])->assertConflict();
    $this->postJson($path, [...$body, 'id' => (string) Str::uuid()])->assertConflict();
    expect(Enquiry::query()->where('organization_id', $org->id)->count())->toBe(1)
        ->and(DB::table('enquiry_fixed_requests')->where('organization_id', $org->id)->count())->toBe(1)
        ->and(DB::table('enquiry_fixed_requests')->where('organization_id', $org->id)->value('snapshot'))->toBe($snapshot->snapshot);
    $sales = '/work/'.$org->slug.'/sales';
    $this->actingAs($actor->user)->get($sales)->assertOk()->assertInertia(fn ($page) => $page->missing('leads.0.fixedRequest'));
    $this->get($sales.'?open=e'.$record->id)->assertOk()->assertInertia(fn ($page) => $page
        ->where('leads.0.fixedRequest.total', '1125.0000')->where('leads.0.fixedRequest.scope_fr', 'Périmètre français')
        ->missing('leads.0.fixedRequest.seller_id'));
    $this->post($sales.'/leads/e'.$record->id.'/stage', ['stage' => 'Discovery'])->assertRedirect()->assertSessionHasNoErrors();
    $opportunity = $record->opportunity()->sole();
    $this->get($sales.'?open=o'.$opportunity->id)->assertOk()->assertInertia(fn ($page) => $page
        ->where('leads.0.fixedRequest.total', '1125.0000')->where('leads.0.fixedRequest.terms_version', 'tested-v1'));
    $otherUser = User::factory()->create();
    app(BootstrapOrganization::class)->handle($otherUser, 'Other organisation', 'other-fixed-request-test', 'XOF');
    $this->actingAs($otherUser)->get($sales.'?open=o'.$opportunity->id)->assertNotFound();
});

it('keeps draft only policies unavailable and refuses unreviewed submissions', function () {
    $this->travelTo(now()->setDate(2026, 6, 1));
    $this->withoutVite();
    [$org, $actor, $offer, $code] = publicFixedFixture(false);
    $path = '/en/offers/'.$code.'/request';
    $this->get($path.'/')->assertNotFound();
    $body = ['id' => (string) Str::uuid(), 'version' => str_repeat('a', 64), 'name' => 'Synthetic guest', 'contact' => 'guest@example.test', 'reviewed' => false];
    $this->postJson($path, $body)->assertUnprocessable()->assertJsonValidationErrors('reviewed');
    $this->postJson($path, [...$body, 'reviewed' => true])->assertConflict();
    expect(Enquiry::query()->where('organization_id', $org->id)->count())->toBe(0);
});

it('does not elevate a general project enquiry into a reviewed request using extra fields', function () {
    $this->travelTo(now()->setDate(2026, 6, 1));
    [$org, $actor, $offer, $code] = publicFixedFixture();
    $this->postJson('/en/contact', [
        'id' => (string) Str::uuid(), 'name' => 'Standard guest', 'contact' => 'standard@example.test',
        'objective' => 'A normal project brief', 'offerIds' => [$code],
        'fixedRequest' => ['code' => $code, 'version' => str_repeat('a', 64)],
        'reviewed' => true, 'total' => '1',
    ])->assertCreated()->assertExactJson(['received' => true]);
    expect(Enquiry::query()->where('organization_id', $org->id)->count())->toBe(1)
        ->and(DB::table('enquiry_fixed_requests')->where('organization_id', $org->id)->count())->toBe(0)
        ->and(SalesOrder::query()->where('organization_id', $org->id)->count())->toBe(0);
});

it('converts only a current reviewed fixed request to one requested order with explicit CRM account and bidirectional source', function () {
    $this->travelTo(now()->setDate(2026, 6, 1));
    $this->withoutVite();
    [$org, $actor, $offer, $code] = publicFixedFixture();
    $path = '/en/offers/'.$code.'/request';
    $version = data_get($this->get($path.'/')->assertOk()->viewData('page'), 'props.fixedRequest.version');
    $this->postJson($path, ['id' => (string) Str::uuid(), 'version' => $version, 'name' => 'Guest for order', 'contact' => 'order@example.test', 'reviewed' => true])->assertCreated();
    $enquiry = Enquiry::query()->where('organization_id', $org->id)->sole();
    $account = Account::query()->create(['organization_id' => $org->id, 'name' => 'Explicit CRM client', 'kind' => 'client', 'status' => 'active']);
    $different = Account::query()->create(['organization_id' => $org->id, 'name' => 'Another CRM client', 'kind' => 'client', 'status' => 'active']);
    $sales = '/work/'.$org->slug.'/sales';
    $create = $sales.'/orders/from-fixed-request/'.$enquiry->id;
    $this->postJson($create, ['account_id' => $account->id])->assertUnauthorized();
    $this->actingAs($actor->user)->get($sales.'?open=e'.$enquiry->id)->assertOk()->assertInertia(fn ($p) => $p
        ->where('leads.0.fixedRequestOrder.state', 'ready')->where('leads.0.fixedRequestOrder.order_id', null));
    $this->post($create, ['account_id' => $account->id, 'total' => '1', 'buyer_accepted_on' => '2026-06-01'])->assertRedirect()->assertSessionHasNoErrors();
    $order = SalesOrder::query()->where('organization_id', $org->id)->sole();
    expect($order->status)->toBe('requested')->and($order->total)->toBe('1125.0000')
        ->and($order->account_id)->toBe($account->id)->and($order->accepted_at)->toBeNull()
        ->and($order->buyer_accepted_on)->toBeNull()->and($order->line?->terms_version)->toBe('tested-v1')
        ->and(DB::table('sales_order_enquiry_sources')->where('organization_id', $org->id)->where('enquiry_id', $enquiry->id)->value('sales_order_id'))->toBe($order->id)
        ->and(DB::table('invoices')->where('organization_id', $org->id)->count())->toBe(0)
        ->and(DB::table('commerce_buyer_claims')->where('organization_id', $org->id)->count())->toBe(0);
    $this->get($sales.'?open=e'.$enquiry->id)->assertOk()->assertInertia(fn ($p) => $p
        ->where('leads.0.fixedRequestOrder.state', 'linked')->where('leads.0.fixedRequestOrder.order_id', $order->id));
    $this->get($sales.'/orders?open='.$order->id)->assertOk()->assertInertia(fn ($p) => $p
        ->where('selected.source_request.lead_key', 'e'.$enquiry->id)->where('selected.status', 'requested'));
    $accountCount = Account::query()->where('organization_id', $org->id)->count();
    $this->post($sales.'/enquiries/'.$enquiry->id.'/convert', ['account_id' => $different->id])->assertSessionHasErrors('account_id');
    $account->forceFill(['status' => 'inactive'])->save();
    $this->post($sales.'/leads/e'.$enquiry->id.'/stage', ['stage' => 'Discovery'])->assertSessionHasErrors('account_id');
    $account->forceFill(['status' => 'active'])->save();
    $this->post($sales.'/leads/e'.$enquiry->id.'/stage', ['stage' => 'Discovery'])->assertRedirect()->assertSessionHasNoErrors();
    $opportunity = $enquiry->opportunity()->sole();
    expect($opportunity->account_id)->toBe($account->id)
        ->and(Account::query()->where('organization_id', $org->id)->count())->toBe($accountCount);
    $this->get($sales.'/orders?open='.$order->id)->assertOk()->assertInertia(fn ($p) => $p
        ->where('selected.source_request.lead_key', 'o'.$opportunity->id));
    $this->get($sales.'?open=o'.$opportunity->id)->assertOk()->assertInertia(fn ($p) => $p
        ->where('leads.0.fixedRequestOrder.order_id', $order->id));
    app(SaveOfferEntry::class)->handle($org, $actor, $offer, $offer->published_content ?? [], 'publish');
    $this->post($create, ['account_id' => $account->id])->assertRedirect($sales.'/orders?open='.$order->id)->assertSessionHasNoErrors();
    $this->post($create, ['account_id' => $different->id])->assertSessionHasErrors('account_id');
    $this->patch($sales.'/orders/'.$order->id.'/cancel', ['revision' => 1, 'reason' => 'Synthetic cancellation'])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($create, ['account_id' => $account->id])->assertRedirect($sales.'/orders?open='.$order->id)->assertSessionHasNoErrors();
    expect(SalesOrder::query()->where('organization_id', $org->id)->count())->toBe(1)
        ->and(DB::table('sales_order_enquiry_sources')->where('organization_id', $org->id)->count())->toBe(1)
        ->and($order->refresh()->status)->toBe('cancelled');
});

it('refuses stale review, wrong existing CRM association, inactive or foreign accounts and ordinary enquiries', function () {
    $this->travelTo(now()->setDate(2026, 6, 1));
    $this->withoutVite();
    [$org, $actor, $offer, $code] = publicFixedFixture();
    $path = '/en/offers/'.$code.'/request';
    $version = data_get($this->get($path.'/')->assertOk()->viewData('page'), 'props.fixedRequest.version');
    $this->postJson($path, ['id' => (string) Str::uuid(), 'version' => $version, 'name' => 'Guest for order', 'contact' => 'order@example.test', 'reviewed' => true])->assertCreated();
    $enquiry = Enquiry::query()->where('organization_id', $org->id)->sole();
    $account = Account::query()->create(['organization_id' => $org->id, 'name' => 'Existing CRM client', 'kind' => 'client', 'status' => 'active']);
    $different = Account::query()->create(['organization_id' => $org->id, 'name' => 'Another CRM client', 'kind' => 'client', 'status' => 'active']);
    $inactive = Account::query()->create(['organization_id' => $org->id, 'name' => 'Inactive CRM client', 'kind' => 'client', 'status' => 'inactive']);
    $foreignUser = User::factory()->create();
    $foreignOrg = app(BootstrapOrganization::class)->handle($foreignUser, 'Foreign organisation', 'foreign-fixed-order', 'XOF');
    $foreign = Account::query()->create(['organization_id' => $foreignOrg->id, 'name' => 'Foreign account', 'kind' => 'client', 'status' => 'active']);
    $sales = '/work/'.$org->slug.'/sales';
    $create = $sales.'/orders/from-fixed-request/'.$enquiry->id;
    $this->actingAs($foreignUser)->post($create, ['account_id' => $foreign->id])->assertNotFound();
    $this->actingAs($actor->user)->post($create, ['account_id' => $foreign->id])->assertNotFound();
    $this->post($create, ['account_id' => $inactive->id])->assertSessionHasErrors('account_id');
    $linked = Contact::query()->create(['organization_id' => $org->id, 'account_id' => $account->id, 'name' => 'Existing CRM contact']);
    $enquiry->forceFill(['contact_id' => $linked->id])->save();
    $this->post($create, ['account_id' => $different->id])->assertSessionHasErrors('account_id');
    $enquiry->forceFill(['status' => 'lost'])->save();
    $this->get($sales.'?open=e'.$enquiry->id)->assertOk()->assertInertia(fn ($p) => $p
        ->where('leads.0.fixedRequestOrder.state', 'closed'));
    $this->post($create, ['account_id' => $account->id])->assertSessionHasErrors('offer_code');
    $enquiry->forceFill(['status' => 'new'])->save();
    app(SaveOfferEntry::class)->handle($org, $actor, $offer, $offer->published_content ?? [], 'publish');
    $this->get($sales.'?open=e'.$enquiry->id)->assertOk()->assertInertia(fn ($p) => $p
        ->where('leads.0.fixedRequestOrder.state', 'stale'));
    $this->post($create, ['account_id' => $account->id])->assertSessionHasErrors('offer_code');
    $this->postJson('/en/contact', ['id' => (string) Str::uuid(), 'name' => 'Normal guest', 'contact' => 'normal@example.test', 'objective' => 'Normal brief'])->assertCreated();
    $ordinary = Enquiry::query()->where('email', 'normal@example.test')->sole();
    $this->post($sales.'/orders/from-fixed-request/'.$ordinary->id, ['account_id' => $account->id])->assertNotFound();
    expect(SalesOrder::query()->where('organization_id', $org->id)->count())->toBe(0)
        ->and(DB::table('sales_order_enquiry_sources')->where('organization_id', $org->id)->count())->toBe(0);
});
