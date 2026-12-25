<?php

use App\Contracts\Access\LegalEntities;
use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Commerce\NullVerifiedCommerceIntents;
use App\Contracts\Commerce\VerifiedCommerceIntents;
use App\Contracts\Commerce\VerifiedEmailFingerprint;
use App\Contracts\Media\MediaSpaceDefinition;
use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SaveOfferEntry;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Catalogue\Actions\ToggleOfferStatus;
use Modules\Catalogue\Models\Offer;
use Modules\Media\Actions\ApproveDigitalRelease;
use Modules\Media\Actions\WithdrawDigitalRelease;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaRight;
use Modules\Media\Models\MediaScan;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Services\LibraryIngest;
use Modules\Portal\Models\CommerceVerifiedIntent;
use Modules\Portal\Services\CommerceIntents;

beforeEach(function () {
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
});

it('records explicit exact server-prepared digital acceptance for a known verified buyer without creating an order or account', function () {
    [$org, , $offer] = verifiedCommerceFixture('intent-accept');
    $buyer = User::factory()->create();
    Auth::guard('web')->setUser($buyer);
    $key = (string) Str::uuid();
    $code = str_replace('_', '-', $offer->code);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $code, 'XOF', today()->toDateString());
    expect($prepared)->not->toBeNull();
    Notification::fake();
    $counts = collect(['users', 'accounts', 'contacts', 'memberships', 'portal_access', 'sales_orders'])->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()]);
    $intent = app(CommerceIntents::class)->accept($org, $buyer, $key, $code, 'XOF', $prepared->intentFingerprint(), true);
    $row = CommerceVerifiedIntent::where('organization_id', $org->id)->sole();
    expect($intent->intentId)->toBe($key)
        ->and($intent->organizationId)->toBe($org->id)
        ->and($intent->buyerUserId)->toBe($buyer->id)
        ->and($intent->emailFingerprint)->toBe(VerifiedEmailFingerprint::for($buyer->email))
        ->and($intent->emailFingerprint)->toStartWith('v1:')
        ->and($intent->emailFingerprint)->not->toBe('v1:'.hash('sha256', strtolower(trim($buyer->email))))
        ->and($intent->purchasePolicyId)->toBe($prepared->purchase->id)
        ->and($intent->total)->toBe('1000.0000')
        ->and($intent->snapshotDigest)->toBe($prepared->intentFingerprint())
        ->and($intent->consumedOrderId)->toBeNull()
        ->and($row->toArray())->not->toHaveKey('email_fingerprint')
        ->and($row->expires_at->diffInMinutes($row->accepted_at, true))->toEqual(15)
        ->and(json_encode($intent, JSON_THROW_ON_ERROR))->not->toContain($buyer->email)
        ->and(json_encode($intent, JSON_THROW_ON_ERROR))->not->toContain($intent->emailFingerprint);
    expect(app(CommerceIntents::class)->accept($org, $buyer, $key, $code, 'XOF', $prepared->intentFingerprint(), true))->toEqual($intent);
    expect(DB::transaction(fn () => app(VerifiedCommerceIntents::class)->lock($org, $buyer, $key)))->toEqual($intent);
    expect(DB::table('audit_events')->where('organization_id', $org->id)->where('action', 'commerce.intent.accepted')->count())->toBe(1);
    foreach ($counts as $table => $count) {
        expect(DB::table($table)->count())->toBe($count);
    }
    Notification::assertNothingSent();
});

it('denies unknown, hidden, stale, foreign and unverified or staff acceptance without leaking a buyer identity', function () {
    [$org, $staff, $offer] = verifiedCommerceFixture('intent-denial');
    $buyer = User::factory()->create();
    Auth::guard('web')->setUser($buyer);
    $unverified = User::factory()->unverified()->create();
    $other = User::factory()->create();
    $outside = app(BootstrapOrganization::class)->handle($other, 'Other', 'intent-other', 'XOF');
    $code = str_replace('_', '-', $offer->code);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $code, 'XOF', today()->toDateString());
    expect($prepared)->not->toBeNull();
    $digest = $prepared->intentFingerprint();
    $service = app(CommerceIntents::class);
    $key = (string) Str::uuid();
    foreach ([false, 'true', 1, null] as $consent) {
        expect(fn () => $service->accept($org, $buyer, $key, $code, 'XOF', $digest, $consent))->toThrow(ValidationException::class);
    }
    expect(fn () => $service->accept($org, $other, $key, $code, 'XOF', $digest, true))->toThrow(ValidationException::class);
    Auth::guard('web')->setUser($unverified);
    expect(fn () => $service->accept($org, $unverified, $key, $code, 'XOF', $digest, true))->toThrow(ValidationException::class);
    Auth::guard('web')->setUser($staff->user);
    expect(fn () => $service->accept($org, $staff->user, $key, $code, 'XOF', $digest, true))->toThrow(ValidationException::class);
    Auth::guard('web')->setUser($buyer);
    expect(fn () => $service->accept($outside, $buyer, $key, $code, 'XOF', $digest, true))->toThrow(ValidationException::class)
        ->and(fn () => $service->accept($org, $buyer, $key, 'missing-offer', 'XOF', $digest, true))->toThrow(ValidationException::class)
        ->and(fn () => $service->accept($org, $buyer, $key, $code, 'EUR', $digest, true))->toThrow(ValidationException::class)
        ->and(fn () => $service->accept($org, $buyer, $key, $code, 'XOF', str_repeat('1', 64), true))->toThrow(ValidationException::class);
    $service->accept($org, $buyer, $key, $code, 'XOF', $digest, true);
    Auth::guard('web')->setUser($other);
    expect(fn () => $service->accept($org, $other, $key, $code, 'XOF', $digest, true))->toThrow(ValidationException::class)
        ->and(DB::transaction(fn () => app(VerifiedCommerceIntents::class)->lock($org, $other, $key)))->toBeNull()
        ->and(DB::transaction(fn () => app(VerifiedCommerceIntents::class)->lock($outside, $buyer, $key)))->toBeNull();
    Auth::guard('web')->setUser($buyer);
    app(ToggleOfferStatus::class)->handle($org, $staff, $offer);
    expect(fn () => $service->accept($org, $buyer, (string) Str::uuid(), $code, 'XOF', $digest, true))->toThrow(ValidationException::class)
        ->and(CommerceVerifiedIntent::count())->toBe(1);
});

it('does not refresh an expired or changed-email intent and fails closed without actual accepted digital order evidence', function () {
    [$org, , $offer] = verifiedCommerceFixture('intent-expiry');
    $buyer = User::factory()->create();
    Auth::guard('web')->setUser($buyer);
    $code = str_replace('_', '-', $offer->code);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $code, 'XOF', today()->toDateString());
    expect($prepared)->not->toBeNull();
    $key = (string) Str::uuid();
    $intent = app(CommerceIntents::class)->accept($org, $buyer, $key, $code, 'XOF', $prepared->intentFingerprint(), true);
    expect(DB::transaction(fn () => app(VerifiedCommerceIntents::class)->markConsumed($org, $buyer, $key, 999999, $intent->snapshotDigest)))->toBeFalse()
        ->and(CommerceVerifiedIntent::sole()->consumed_order_id)->toBeNull();
    $null = new NullVerifiedCommerceIntents;
    expect($null->lock($org, $buyer, $key))->toBeNull()->and($null->markConsumed($org, $buyer, $key, 999999, $intent->snapshotDigest))->toBeFalse();
    $original = $buyer->email;
    $buyer->forceFill(['email' => 'changed-intent@example.test', 'email_verified_at' => now()])->save();
    expect(DB::transaction(fn () => app(VerifiedCommerceIntents::class)->lock($org, $buyer, $key)))->toBeNull();
    $buyer->forceFill(['email' => $original, 'email_verified_at' => now()])->save();
    Carbon::setTestNow(now()->addMinutes(15));
    try {
        expect(DB::transaction(fn () => app(VerifiedCommerceIntents::class)->lock($org, $buyer, $key)))->toBeNull()
            ->and(fn () => app(CommerceIntents::class)->accept($org, $buyer, $key, $code, 'XOF', $prepared->intentFingerprint(), true))->toThrow(ValidationException::class);
    } finally {
        Carbon::setTestNow();
    }
    expect(CommerceVerifiedIntent::sole()->accepted_at->toISOString())->toBe($intent->acceptedAt);
    expect(fn () => CommerceVerifiedIntent::sole()->forceFill(['total' => '1.0000'])->save())->toThrow(LogicException::class);
    $migration = require base_path('Modules/Portal/database/migrations/2026_12_25_050700_create_commerce_verified_intents.php');
    expect(fn () => $migration->down())->toThrow(RuntimeException::class);
    expect(Schema::hasTable('commerce_verified_intents'))->toBeTrue();
});

/** @return array{Organization,Membership,Offer,int} */
function verifiedCommerceFixture(string $slug): array
{
    Storage::fake('local');
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic seller', $slug, 'XOF');
    $actor = Membership::where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
    $libraryId = app(MediaSpaces::class)->ensureSpace($org->id, $actor->id, new MediaSpaceDefinition('commerce-releases', 'Private release files', 'catalogue'));
    $library = MediaLibrary::findOrFail($libraryId);
    $ingest = app(LibraryIngest::class);
    $item = $ingest->file($org, $library, 'Packages', $actor, 'Guide', 'guide.txt', 'Synthetic download')['item'];
    $evidence = $ingest->file($org, $library, 'Rights', $actor, 'Rights evidence', 'evidence.txt', 'Synthetic rights review')['item'];
    $version = MediaVersion::findOrFail($item->current_version_id);
    $evidenceVersion = MediaVersion::findOrFail($evidence->current_version_id);
    foreach ([$version->asset_id, $evidenceVersion->asset_id] as $assetId) {
        MediaScan::create(['organization_id' => $org->id, 'asset_id' => $assetId, 'engine' => 'fixture-engine', 'signature_version' => 'fixture-signatures', 'result' => 'clean', 'scanned_at' => now()]);
    }
    $right = MediaRight::create(['organization_id' => $org->id, 'version_id' => $version->id, 'rights_holder' => 'Synthetic rightsholder', 'license' => 'Synthetic licence', 'permitted_use' => 'Commercial distribution confirmed by fixture', 'public_use' => false, 'evidence_id' => $evidenceVersion->asset_id, 'starts' => today()->toDateString()]);
    $release = app(ApproveDigitalRelease::class)->handle($org, $actor, $version->id, $right->id, 'Edition 1', true);
    $offer = app(SaveOfferEntry::class)->handle($org, $actor, null, ['service' => 'technology', 'price' => 1000, 'en' => ['title' => 'Synthetic download'], 'fr' => ['title' => 'Téléchargement test']], 'publish');
    $terms = ['mode' => 'digital', 'fulfilment' => 'template', 'access_window' => 'non_expiring', 'release_id' => $release->id, 'seller_id' => app(LegalEntities::class)->primary($org->id)?->id, 'currency' => 'XOF', 'minor_units' => 0, 'net' => '1000', 'tax_rate' => '0', 'tax_policy' => 'Synthetic policy', 'terms_version' => 'test-v1', 'terms_en' => 'Test terms', 'terms_fr' => 'Conditions test', 'scope_en' => 'Test scope', 'scope_fr' => 'Périmètre test', 'effective_from' => today()->subDay()->toDateString(), 'effective_to' => today()->addDays(5)->toDateString()];
    $draft = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, $terms, null);
    app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $draft->id);

    return [$org, $actor, $offer, $release->id];
}

it('uses only the current key and verified identity epoch and retains history after account deletion', function () {
    [$org, , $offer] = verifiedCommerceFixture('intent-key');
    $buyer = User::factory()->create();
    Auth::guard('web')->setUser($buyer);
    $code = str_replace('_', '-', $offer->code);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $code, 'XOF', today()->toDateString());
    expect($prepared)->not->toBeNull();
    $service = app(CommerceIntents::class);
    $key = (string) Str::uuid();
    $intent = $service->accept($org, $buyer, $key, $code, 'XOF', $prepared->intentFingerprint(), true);
    $oldKey = config('app.key');
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    expect(VerifiedEmailFingerprint::for($buyer->email))->not->toBe($intent->emailFingerprint)
        ->and(DB::transaction(fn () => app(VerifiedCommerceIntents::class)->lock($org, $buyer, $key)))->toBeNull();
    config(['app.key' => '']);
    expect(VerifiedEmailFingerprint::for($buyer->email))->toBeNull()
        ->and(fn () => $service->accept($org, $buyer, (string) Str::uuid(), $code, 'XOF', $prepared->intentFingerprint(), true))->toThrow(ValidationException::class);
    config(['app.key' => $oldKey]);
    $now = now()->addSeconds(2);
    Carbon::setTestNow($now);
    try {
        $buyer->forceFill(['email_verified_at' => $now])->save();
        expect(DB::transaction(fn () => app(VerifiedCommerceIntents::class)->lock($org, $buyer, $key)))->toBeNull();
    } finally {
        Carbon::setTestNow();
    }
    $email = $buyer->email;
    $buyer->delete();
    $replacement = User::factory()->create(['email' => $email]);
    Auth::guard('web')->setUser($replacement);
    expect(CommerceVerifiedIntent::sole()->buyer_user_id)->toBeNull()
        ->and(DB::transaction(fn () => app(VerifiedCommerceIntents::class)->lock($org, $replacement, $key)))->toBeNull()
        ->and(fn () => $service->accept($org, $replacement, $key, $code, 'XOF', $prepared->intentFingerprint(), true))->toThrow(ValidationException::class);
});

it('refuses new acceptance once the actual reviewed release is withdrawn', function () {
    [$org, $staff, $offer, $releaseId] = verifiedCommerceFixture('intent-withdrawn');
    $buyer = User::factory()->create();
    Auth::guard('web')->setUser($buyer);
    $code = str_replace('_', '-', $offer->code);
    $read = app(PreparedDigitalOffers::class);
    $prepared = $read->find($org->id, $code, 'XOF', today()->toDateString());
    expect($prepared)->not->toBeNull();
    $digest = $prepared->intentFingerprint();
    app(WithdrawDigitalRelease::class)->handle($org, $staff, $releaseId);
    expect($read->find($org->id, $code, 'XOF', today()->toDateString()))->toBeNull()
        ->and(fn () => app(CommerceIntents::class)->accept($org, $buyer, (string) Str::uuid(), $code, 'XOF', $digest, true))->toThrow(ValidationException::class)
        ->and(CommerceVerifiedIntent::count())->toBe(0);
});
