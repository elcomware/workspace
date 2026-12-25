<?php

use App\Contracts\Catalogue\EntitlementWindowAuthority;
use App\Contracts\Catalogue\PreparedDigitalOffer;
use App\Contracts\Commerce\VerifiedCommerceIntents;
use App\Contracts\Sales\AcceptedDigitalOrders;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Catalogue\Actions\SaveOfferEntry;
use Modules\Catalogue\Models\OfferPurchasePolicy;
use Modules\Portal\Services\CommerceIntents;
use Modules\Sales\Actions\RequestOrder;
use Modules\Sales\Actions\ReviewOrder;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\SalesCommerceBuyer;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Services\DigitalOrderPin;
use Tests\Support\Commerce\DigitalOrderFixture;

it('does not create a canonical order without a currently authenticated verified buyer intent', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic digital', 'digital-no-proof', 'XOF');
    $buyer = User::factory()->create();
    expect(app(DigitalOrderAcceptance::class)->accept($org, $buyer, (string) Str::uuid()))->toBeNull();
    $this->actingAs($buyer);
    expect(app(DigitalOrderAcceptance::class)->accept($org, $buyer, (string) Str::uuid()))->toBeNull()
        ->and(SalesOrder::query()->where('organization_id', $org->id)->count())->toBe(0)
        ->and(SalesCommerceBuyer::query()->where('organization_id', $org->id)->count())->toBe(0);
});

it('consumes actual verified consent once into the canonical same order identity without staff, client grants or payment', function () {
    [$org, $actor, $offer, $prepared, $buyer] = DigitalOrderFixture::create('digital-order-proof');
    $unrelated = Account::query()->create(['organization_id' => $org->id, 'name' => 'Unrelated existing CRM', 'kind' => 'client', 'status' => 'active']);
    Contact::query()->create(['organization_id' => $org->id, 'account_id' => $unrelated->id, 'name' => 'Other contact', 'email' => $buyer->email]);
    $this->actingAs($buyer);
    $intentId = (string) Str::uuid();
    $intent = app(CommerceIntents::class)->accept($org, $buyer, $intentId, $prepared->purchase->offerCode, 'XOF', $prepared->intentFingerprint(), true);
    $acceptance = app(DigitalOrderAcceptance::class);
    $before = DB::table('invoices')->where('organization_id', $org->id)->count();
    $accepted = $acceptance->accept($org, $buyer, $intentId);
    expect($accepted)->not->toBeNull()
        ->and($accepted?->order->origin)->toBe('digital')
        ->and($accepted?->order->total)->toBe('1200.0000')
        ->and($accepted?->buyerUserId)->toBe($buyer->id)
        ->and($accepted?->snapshotDigest)->toBe($prepared->intentFingerprint())
        ->and($accepted?->release?->versionId)->toBe($prepared->release?->versionId)
        ->and($accepted?->order->accountId)->not->toBe($unrelated->id);
    $order = SalesOrder::query()->findOrFail($accepted->order->orderId);
    expect($order->requested_by)->toBeNull()
        ->and($order->accepted_by)->toBeNull()
        ->and($order->request_id)->toBe($intentId)
        ->and($order->buyer_email_fingerprint)->toBe($intent->emailFingerprint)
        ->and($order->toArray())->not->toHaveKey('buyer_email_fingerprint')
        ->and($acceptance->accept($org, $buyer, $intentId)?->order->orderId)->toBe($order->id)
        ->and(app(AcceptedOrders::class)->find($org->id, $order->id)?->origin)->toBe('digital')
        ->and(app(AcceptedDigitalOrders::class)->find($org->id, $order->id)?->order->lineId)->toBe($order->line?->id)
        ->and(SalesCommerceBuyer::query()->where('organization_id', $org->id)->count())->toBe(1)
        ->and(Membership::query()->where('organization_id', $org->id)->where('user_id', $buyer->id)->exists())->toBeFalse()
        ->and(DB::table('invoices')->where('organization_id', $org->id)->count())->toBe($before);
    expect(fn () => app(ReviewOrder::class)->accept($org, $actor, $order, 0, $order->buyer_accepted_on->toDateString(), $intentId))->toThrow(ValidationException::class);
    expect(fn () => app(RequestOrder::class)->handle($org, $actor, $unrelated->id, $prepared->purchase->offerCode, 'XOF', $prepared->purchase->id, $intentId))->toThrow(ValidationException::class);
    expect(fn () => $order->forceFill(['total' => '9'])->save())->toThrow(LogicException::class);
    expect(fn () => DB::transaction(fn () => DB::table('sales_order_lines')->where('sales_order_id', $order->id)->update(['origin' => 'fixed_request'])))
        ->toThrow(QueryException::class);
    if (DB::getDriverName() === 'pgsql') {
        expect(fn () => DB::transaction(fn () => DB::table('sales_orders')->where('id', $order->id)->update(['requested_by' => $actor->id])))
            ->toThrow(QueryException::class);
        expect(fn () => DB::transaction(fn () => DB::table('sales_orders')->where('id', $order->id)->update(['status' => 'requested'])))
            ->toThrow(QueryException::class);
    }
    $migration = require base_path('Modules/Sales/database/migrations/2026_12_25_050800_add_verified_digital_order_origin.php');
    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Verified digital orders must be preserved');
    $buyer->forceFill(['email' => 'changed@example.test', 'email_verified_at' => now()])->save();
    expect($acceptance->accept($org, $buyer, $intentId))->toBeNull();
    expect(SalesOrder::query()->where('organization_id', $org->id)->count())->toBe(1);
    $newIntent = (string) Str::uuid();
    app(CommerceIntents::class)->accept($org, $buyer, $newIntent, $prepared->purchase->offerCode, 'XOF', $prepared->intentFingerprint(), true);
    $second = $acceptance->accept($org, $buyer, $newIntent);
    expect($second?->order->orderId)->not->toBe($order->id)
        ->and($second?->order->accountId)->toBe($order->account_id)
        ->and(SalesCommerceBuyer::query()->where('organization_id', $org->id)->count())->toBe(1)
        ->and($order->refresh()->buyer_email_fingerprint)->toBe($intent->emailFingerprint)
        ->and(Contact::query()->where('organization_id', $org->id)->where('account_id', $order->account_id)->sole()->email)->toBe('changed@example.test')
        ->and(Contact::query()->where('organization_id', $org->id)->where('account_id', $order->account_id)->sole()->consent_at)->toBeNull();
    $buyer->delete();
    expect(app(AcceptedDigitalOrders::class)->find($org->id, $order->id))->toBeNull()
        ->and(app(AcceptedOrders::class)->find($org->id, $order->id)?->total)->toBe('1200.0000');
    $this->withoutVite()->actingAs($actor->user)->get("/work/{$org->slug}/sales/orders?open={$order->id}")->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('sales/orders')->where('selected.origin', 'digital')->where('selected.acceptance_reference', null)
            ->missing('selected.buyer_email_fingerprint')->where('table.rows.0.origin', 'digital'));
});

it('rejects stale prepared policy, wrong current user and rollback when the durable intent cannot be consumed', function () {
    [$org, $actor, $offer, $prepared, $buyer] = DigitalOrderFixture::create('digital-rollback-proof');
    $this->actingAs($buyer);
    $intentId = (string) Str::uuid();
    $service = app(CommerceIntents::class);
    $service->accept($org, $buyer, $intentId, $prepared->purchase->offerCode, 'XOF', $prepared->intentFingerprint(), true);
    $this->actingAs(User::factory()->create());
    expect(app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intentId))->toBeNull();
    $this->actingAs($buyer);
    $witness = Mockery::mock(VerifiedCommerceIntents::class);
    $witness->shouldReceive('lock')->andReturnUsing(fn ($organization, $user, $id) => $service->lock($organization, $user, $id));
    $witness->shouldReceive('markConsumed')->andReturn(false);
    app()->instance(VerifiedCommerceIntents::class, $witness);
    expect(fn () => app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intentId))->toThrow(ValidationException::class);
    expect(SalesOrder::query()->where('organization_id', $org->id)->count())->toBe(0)
        ->and(SalesCommerceBuyer::query()->where('organization_id', $org->id)->count())->toBe(0)
        ->and(Account::query()->where('organization_id', $org->id)->count())->toBe(0);
    app()->instance(VerifiedCommerceIntents::class, $service);
    app(SaveOfferEntry::class)->handle($org, $actor, $offer, $offer->published_content ?? [], 'publish');
    expect(app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intentId))->toBeNull()
        ->and(SalesOrder::query()->where('organization_id', $org->id)->count())->toBe(0);
});

it('retains exact v2 reviewed access facts across later publication, while legacy v1 stays readable but ineligible', function () {
    [$org, $actor, $offer, $prepared, $buyer] = DigitalOrderFixture::create('digital-window-history');
    $this->actingAs($buyer);
    $intentId = (string) Str::uuid();
    app(CommerceIntents::class)->accept($org, $buyer, $intentId, $prepared->purchase->offerCode, 'XOF', $prepared->intentFingerprint(), true);
    $accepted = app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intentId);
    expect($accepted?->accessWindow?->nonExpiring)->toBeTrue()
        ->and($accepted?->accessWindow?->startBasis)->toBe('verified_settlement');
    $order = $accepted->order;
    $authority = app(EntitlementWindowAuthority::class);
    $window = $authority->find($org->id, $order->orderId, $order->lineId);
    expect($window?->nonExpiring)->toBeTrue()
        ->and($window?->purchasePolicyId)->toBe($prepared->purchase->id)
        ->and($window?->snapshotDigest)->toBe($prepared->intentFingerprint())
        ->and($authority->find($org->id, $order->orderId, $order->lineId + 1))->toBeNull();
    app(SaveOfferEntry::class)->handle($org, $actor, $offer, $offer->published_content ?? [], 'publish');
    expect($authority->find($org->id, $order->orderId, $order->lineId)?->policyDigest)->toBe($window?->policyDigest);
    // Test-only corruption simulation: an immutable approved policy row must not be mistaken for another commercial scope.
    $policy = OfferPurchasePolicy::query()->findOrFail($prepared->purchase->id);
    $originalTerms = $policy->terms;
    foreach (['seller_id' => $order->sellerId + 1, 'currency' => 'EUR', 'terms_version' => 'other', 'total' => '1.0000', 'minor_units' => 2] as $key => $changed) {
        DB::table('offer_purchase_policies')->where('id', $policy->id)->update(['terms' => json_encode([...$originalTerms, $key => $changed], JSON_THROW_ON_ERROR)]);
        expect($authority->find($org->id, $order->orderId, $order->lineId))->toBeNull();
    }
    DB::table('offer_purchase_policies')->where('id', $policy->id)->update(['terms' => json_encode($originalTerms, JSON_THROW_ON_ERROR)]);
    expect($authority->find($org->id, $order->orderId, $order->lineId)?->policyDigest)->toBe($window?->policyDigest);

    // Import-shaped test-only fixture: simulate a retained v1 order and policy from the earlier release.
    // Never runs against a deployed or owner's database; intentionally bypasses application append-only writes only in this synthetic test.
    $legacy = new PreparedDigitalOffer($prepared->purchase, $prepared->release, null, null, null, null);
    $legacyPin = DigitalOrderPin::store($legacy);
    DB::table('sales_order_lines')->where('organization_id', $org->id)->where('id', $order->lineId)->update(['digital_delivery' => json_encode($legacyPin, JSON_THROW_ON_ERROR)]);
    DB::table('sales_orders')->where('organization_id', $org->id)->where('id', $order->orderId)->update(['request_hash' => $legacy->intentFingerprint()]);
    DB::table('commerce_verified_intents')->where('organization_id', $org->id)->where('intent_id', $intentId)->update(['snapshot_digest' => $legacy->intentFingerprint()]);
    $legacyRead = app(AcceptedDigitalOrders::class)->find($org->id, $order->orderId);
    expect($legacyRead?->snapshotDigest)->toBe($legacy->intentFingerprint())
        ->and($legacyRead?->accessWindow)->toBeNull()
        ->and(app(AcceptedOrders::class)->find($org->id, $order->orderId)?->total)->toBe($order->total)
        ->and($authority->find($org->id, $order->orderId, $order->lineId))->toBeNull()
        ->and(app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intentId)?->order->orderId)->toBe($order->orderId);
});
