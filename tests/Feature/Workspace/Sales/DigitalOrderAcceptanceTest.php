<?php

use App\Contracts\Access\LegalEntities;
use App\Contracts\Catalogue\PreparedDigitalOffer;
use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Commerce\VerifiedCommerceIntents;
use App\Contracts\Media\MediaSpaceDefinition;
use App\Contracts\Media\MediaSpaces;
use App\Contracts\Sales\AcceptedDigitalOrders;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SaveOfferEntry;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Catalogue\Models\Offer;
use Modules\Media\Actions\ApproveDigitalRelease;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaRight;
use Modules\Media\Models\MediaScan;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Services\LibraryIngest;
use Modules\Portal\Services\CommerceIntents;
use Modules\Sales\Actions\RequestOrder;
use Modules\Sales\Actions\ReviewOrder;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\SalesCommerceBuyer;
use Modules\Sales\Models\SalesOrder;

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

/** @return array{Organization,Membership,Offer,PreparedDigitalOffer,User} */
function actualDigitalOrderFixture(string $slug): array
{
    Storage::fake('local');
    Storage::fake('public');
    config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic digital seller', $slug, 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
    $libraryId = app(MediaSpaces::class)->ensureSpace($org->id, $actor->id, new MediaSpaceDefinition('commerce-releases', 'Private release files', 'catalogue'));
    $library = MediaLibrary::findOrFail($libraryId);
    $ingest = app(LibraryIngest::class);
    $item = $ingest->file($org, $library, 'Packages', $actor, 'Guide', 'guide.txt', 'Synthetic purchased file')['item'];
    $evidence = $ingest->file($org, $library, 'Rights', $actor, 'Rights', 'review.txt', 'Synthetic reviewed evidence')['item'];
    $version = MediaVersion::with('asset')->findOrFail($item->current_version_id);
    $evidenceVersion = MediaVersion::findOrFail($evidence->current_version_id);
    foreach ([$version->asset_id, $evidenceVersion->asset_id] as $asset) {
        MediaScan::create(['organization_id' => $org->id, 'asset_id' => $asset, 'engine' => 'fixture', 'signature_version' => 'test', 'result' => 'clean', 'scanned_at' => now()]);
    }
    $right = MediaRight::create(['organization_id' => $org->id, 'version_id' => $version->id, 'rights_holder' => 'Synthetic owner', 'license' => 'Synthetic review', 'permitted_use' => 'Commercial distribution reviewed', 'public_use' => false, 'evidence_id' => $evidenceVersion->asset_id, 'starts' => now()->toDateString()]);
    $release = app(ApproveDigitalRelease::class)->handle($org, $actor, $version->id, $right->id, 'Edition 1', true);
    $offer = app(SaveOfferEntry::class)->handle($org, $actor, null, ['service' => 'technology', 'price' => 999, 'en' => ['title' => 'Synthetic template'], 'fr' => ['title' => 'Modèle test']], 'publish');
    $seller = app(LegalEntities::class)->primary($org->id);
    $draft = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, [
        'mode' => 'digital', 'fulfilment' => 'template', 'seller_id' => $seller?->id, 'currency' => 'XOF', 'minor_units' => 0,
        'net' => '1200', 'tax_rate' => '0', 'tax_policy' => 'Synthetic test only', 'terms_version' => 'test-1',
        'scope_en' => 'One reviewed file', 'scope_fr' => 'Un fichier validé', 'terms_en' => 'Terms', 'terms_fr' => 'Conditions',
        'effective_from' => now()->subDay()->toDateString(), 'effective_to' => now()->addDay()->toDateString(), 'release_id' => $release->id,
    ], null);
    app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $draft->id);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, str_replace('_', '-', $offer->code), 'XOF', today()->toDateString());
    if ($prepared === null) {
        throw new LogicException('Synthetic prepared policy missing.');
    }

    return [$org, $actor, $offer, $prepared, User::factory()->create()];
}

it('consumes actual verified consent once into the canonical same order identity without staff, client grants or payment', function () {
    [$org, $actor, $offer, $prepared, $buyer] = actualDigitalOrderFixture('digital-order-proof');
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
    [$org, $actor, $offer, $prepared, $buyer] = actualDigitalOrderFixture('digital-rollback-proof');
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
