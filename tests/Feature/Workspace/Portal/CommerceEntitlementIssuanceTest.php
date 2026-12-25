<?php

use App\Contracts\Catalogue\EntitlementWindowAuthority;
use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Catalogue\ReviewedEntitlementWindow;
use App\Contracts\Commerce\DigitalCapabilities;
use App\Contracts\Commerce\DigitalCapability;
use App\Contracts\Commerce\DigitalEntitlementIssuance;
use App\Contracts\Commerce\EligibleDigitalReleases;
use App\Contracts\Commerce\GenerationPayloadAuthority;
use App\Contracts\Commerce\PrivateDigitalDeliveryAuthority;
use App\Contracts\Commerce\ValidatedGenerationPayload;
use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderAccessHoldSnapshot;
use App\Contracts\Finance\OrderSettlementAuthority;
use App\Contracts\Finance\VerifiedOrderSettlementSnapshot;
use App\Contracts\Sales\AcceptedDigitalOrderSnapshot;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Finance\Models\Invoice;
use Modules\Media\Actions\WithdrawDigitalRelease;
use Modules\Portal\Models\CommerceEntitlementGrant;
use Modules\Portal\Services\Commerce\ManageEntitlementRestrictions;
use Modules\Portal\Services\Commerce\ReserveGeneration;
use Modules\Portal\Services\CommerceIntents;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Commerce\DigitalOrderFixture;

/** @return array{Organization,User,AcceptedDigitalOrderSnapshot} */
function entitlementOrderFixture(string $slug, ?int $accessDays = null): array
{
    [$org, $actor, $offer, $prepared, $buyer] = DigitalOrderFixture::create($slug, accessDays: $accessDays);
    auth()->guard('web')->setUser($buyer);
    $intent = (string) Str::uuid();
    app(CommerceIntents::class)->accept($org, $buyer, $intent, $prepared->purchase->offerCode, $prepared->purchase->currency, $prepared->intentFingerprint(), true);
    $accepted = app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intent);
    if ($accepted === null) {
        throw new LogicException('Actual synthetic accepted order missing.');
    }

    return [$org, $buyer, $accepted];
}

/** Test-only explicit authoritative witness, not a payment, invoice, receipt or provider capture. */
function settlementFixture(AcceptedDigitalOrderSnapshot $accepted, string $digest = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', int $revision = 1): VerifiedOrderSettlementSnapshot
{
    $order = $accepted->order;

    // Synthetic existing paid-looking invoice. It is deliberately NOT independently verified or posted.
    $invoice = Invoice::query()->firstOrCreate([
        'organization_id' => $order->organizationId, 'account_id' => $order->accountId,
        'legal_entity_id' => $order->sellerId, 'reference' => 'SYNTHETIC-ENTITLEMENT-'.$order->orderId,
    ], ['issued_on' => now()->toDateString(), 'due_on' => now()->toDateString(), 'currency' => $order->currency, 'status' => 'paid']);

    return new VerifiedOrderSettlementSnapshot($order->organizationId, $order->orderId, $order->lineId, $order->accountId, $order->sellerId, $invoice->id,
        $order->currency, $order->minorUnits, $order->total, $order->total, $digest, $revision, $order->acceptedAt);
}

function windowFixture(AcceptedDigitalOrderSnapshot $accepted, ?int $days = null, bool $nonExpiring = true): ReviewedEntitlementWindow
{
    $order = $accepted->order;

    return new ReviewedEntitlementWindow($order->organizationId, $order->orderId, $order->lineId, $order->purchasePolicyId, $accepted->snapshotDigest,
        'reviewed-test-window-v1', str_repeat('b', 64), 'verified_settlement', $days, $nonExpiring);
}

function bindEntitlementAuthority(AcceptedDigitalOrderSnapshot $accepted, ?VerifiedOrderSettlementSnapshot $settlement, ?ReviewedEntitlementWindow $window, ?OrderAccessHoldSnapshot $holds): void
{
    $order = $accepted->order;
    $finance = Mockery::mock(OrderSettlementAuthority::class);
    $finance->shouldReceive('lock')->with($order->organizationId, $order->orderId)->andReturn($settlement);
    app()->instance(OrderSettlementAuthority::class, $finance);
    $policy = Mockery::mock(EntitlementWindowAuthority::class);
    $policy->shouldReceive('find')->with($order->organizationId, $order->orderId, $order->lineId)->andReturn($window);
    app()->instance(EntitlementWindowAuthority::class, $policy);
    $restriction = Mockery::mock(OrderAccessHolds::class);
    $restriction->shouldReceive('lock')->with($order->organizationId, $order->orderId)->andReturn($holds);
    app()->instance(OrderAccessHolds::class, $restriction);
}

it('never grants an actual accepted digital order without authoritative full settlement and explicitly reviewed access window', function () {
    [$org, $buyer, $accepted] = entitlementOrderFixture('entitlement-no-authority');
    $order = $accepted->order;
    $settlement = settlementFixture($accepted);
    expect(app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId))->toBeNull();
    $holds = new OrderAccessHoldSnapshot($org->id, $order->orderId, $order->lineId, 0, 0);
    bindEntitlementAuthority($accepted, $settlement, null, $holds);
    expect(app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId))->toBeNull()
        ->and(CommerceEntitlementGrant::query()->count())->toBe(0);
});

it('pins actual buyer line and reviewed source to exactly one immutable grant using explicit synthetic full-proof authority', function () {
    [$org, $buyer, $accepted] = entitlementOrderFixture('entitlement-issue-proof');
    $order = $accepted->order;
    $holds = new OrderAccessHoldSnapshot($org->id, $order->orderId, $order->lineId, 0, 0);
    $settlement = settlementFixture($accepted);
    bindEntitlementAuthority($accepted, $settlement, windowFixture($accepted), $holds);
    $service = app(DigitalEntitlementIssuance::class);
    $grant = $service->issue($org, $order->orderId);
    expect($grant)->not->toBeNull()
        ->and($grant?->buyerUserId)->toBe($buyer->id)
        ->and($grant?->orderId)->toBe($order->orderId)
        ->and($grant?->lineId)->toBe($order->lineId)
        ->and($grant?->generation)->toBe(1)
        ->and($grant?->expiresAt)->toBeNull()
        ->and($service->issue($org, $order->orderId)?->id)->toBe($grant?->id);
    $record = CommerceEntitlementGrant::query()->sole();
    expect($record->snapshot_digest)->toBe($accepted->snapshotDigest)
        ->and($record->evidence_digest)->toBe($settlement->evidenceDigest)
        ->and($record->delivery['release']['versionId'])->toBe($accepted->release?->versionId);
    expect(fn () => $record->forceFill(['generation' => 2])->save())->toThrow(LogicException::class);
    $migration = require base_path('Modules/Portal/database/migrations/2026_12_25_060000_create_commerce_entitlement_grants.php');
    expect(fn () => $migration->down())->toThrow(RuntimeException::class);
    bindEntitlementAuthority($accepted, settlementFixture($accepted, str_repeat('c', 64), 2), windowFixture($accepted), $holds);
    expect(app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId))->toBeNull()
        ->and(CommerceEntitlementGrant::query()->count())->toBe(1);
});

it('fails closed on every mismatched full-proof scope, unknown or held C5 state, and unreviewed access window', function () {
    [$org, $buyer, $accepted] = entitlementOrderFixture('entitlement-scope');
    $order = $accepted->order;
    $settlement = settlementFixture($accepted);
    $window = windowFixture($accepted);
    $clear = new OrderAccessHoldSnapshot($org->id, $order->orderId, $order->lineId, 0, 0);
    foreach ([
        ['organizationId' => $org->id + 1], ['orderId' => $order->orderId + 1], ['lineId' => $order->lineId + 1],
        ['accountId' => $order->accountId + 1], ['sellerId' => $order->sellerId + 1], ['invoiceId' => 0], ['currency' => 'EUR'],
        ['minorUnits' => 2], ['verifiedAmount' => '1.0000'], ['total' => '1.0000'], ['revision' => 0], ['evidenceDigest' => 'missing'],
        ['verifiedFullAt' => now()->addDay()->toISOString()], ['verifiedFullAt' => now()->subDay()->toISOString()],
    ] as $change) {
        $altered = new VerifiedOrderSettlementSnapshot(...[...get_object_vars($settlement), ...$change]);
        bindEntitlementAuthority($accepted, $altered, $window, $clear);
        expect(app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId))->toBeNull();
    }
    foreach ([null, new OrderAccessHoldSnapshot($org->id, $order->orderId, $order->lineId, 1, 1), new OrderAccessHoldSnapshot($org->id, $order->orderId, $order->lineId + 1, 0, 0)] as $holds) {
        bindEntitlementAuthority($accepted, $settlement, $window, $holds);
        expect(app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId))->toBeNull();
    }
    foreach ([
        ['snapshotDigest' => str_repeat('9', 64)], ['startBasis' => 'first_login'], ['nonExpiring' => false], ['policyVersion' => ''],
        ['durationDays' => 1], ['policyDigest' => 'missing'],
    ] as $change) {
        $altered = new ReviewedEntitlementWindow(...[...get_object_vars($window), ...$change]);
        bindEntitlementAuthority($accepted, $settlement, $altered, $clear);
        expect(app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId))->toBeNull();
    }
    expect(CommerceEntitlementGrant::query()->count())->toBe(0);
});

it('keeps the original finite expiry even after delay and refuses revoked private source or changed buyer proof', function () {
    [$org, $buyer, $accepted] = entitlementOrderFixture('entitlement-expiry', 1);
    $order = $accepted->order;
    $settlement = settlementFixture($accepted);
    $clear = new OrderAccessHoldSnapshot($org->id, $order->orderId, $order->lineId, 0, 0);
    bindEntitlementAuthority($accepted, $settlement, windowFixture($accepted, 1, false), $clear);
    $record = app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId);
    expect($record?->expiresAt)->not->toBeNull();
    $this->travel(1)->days();
    expect(app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId))->toBeNull()
        ->and(CommerceEntitlementGrant::query()->sole()->expires_at?->toISOString())->toBe($record?->expiresAt);
    $this->travelBack();
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    app(WithdrawDigitalRelease::class)->handle($org, $actor, $accepted->release->id);
    expect(app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId))->toBeNull()
        ->and(CommerceEntitlementGrant::query()->count())->toBe(1);
    $buyer->delete();
    expect(CommerceEntitlementGrant::query()->sole()->buyer_user_id)->toBeNull()
        ->and(app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId))->toBeNull();
});

it('enforces exact same-order line and consumed intent references even inside one tenant', function () {
    [$org, $buyer, $accepted] = entitlementOrderFixture('entitlement-exact-fks');
    $order = $accepted->order;
    $clear = new OrderAccessHoldSnapshot($org->id, $order->orderId, $order->lineId, 0, 0);
    bindEntitlementAuthority($accepted, settlementFixture($accepted), windowFixture($accepted), $clear);
    $grant = app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId);
    expect($grant)->not->toBeNull();
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $order->offerCode, $order->currency, today()->toDateString());
    $otherIntent = (string) Str::uuid();
    app(CommerceIntents::class)->accept($org, $buyer, $otherIntent, $order->offerCode, $order->currency, $prepared->intentFingerprint(), true);
    $other = app(DigitalOrderAcceptance::class)->accept($org, $buyer, $otherIntent);
    expect($other)->not->toBeNull();
    foreach ([['line_id' => $other->order->lineId], ['intent_id' => $otherIntent]] as $change) {
        expect(fn () => DB::transaction(fn () => DB::table('commerce_entitlement_grants')->where('id', $grant->id)->update($change)))
            ->toThrow(QueryException::class);
    }
    expect(CommerceEntitlementGrant::query()->count())->toBe(1);
});

it('independently holds, releases and terminally revokes the same immutable entitlement under current manager permission', function () {
    [$org, $buyer, $accepted] = entitlementOrderFixture('entitlement-local-cases');
    $order = $accepted->order;
    $holds = new OrderAccessHoldSnapshot($org->id, $order->orderId, $order->lineId, 0, 0);
    bindEntitlementAuthority($accepted, settlementFixture($accepted), windowFixture($accepted), $holds);
    $issue = app(DigitalEntitlementIssuance::class);
    $grant = $issue->issue($org, $order->orderId);
    expect($grant)->not->toBeNull();
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    auth()->guard('web')->setUser($actor->user);
    $cases = app(ManageEntitlementRestrictions::class);
    $a = $cases->hold($org, $actor, $grant->id, 0, 'Case synthetic A');
    $b = $cases->hold($org, $actor, $grant->id, 1, 'Case synthetic B');
    expect($issue->issue($org, $order->orderId))->toBeNull();
    $cases->release($org, $actor, $grant->id, 2, $a, 'Case A resolved');
    expect($issue->issue($org, $order->orderId))->toBeNull();
    $cases->release($org, $actor, $grant->id, 3, $b, 'Case B resolved');
    expect($issue->issue($org, $order->orderId)?->id)->toBe($grant->id);
    $cases->revoke($org, $actor, $grant->id, 4, 'Terminal synthetic review');
    expect($issue->issue($org, $order->orderId))->toBeNull()
        ->and(CommerceEntitlementGrant::query()->count())->toBe(1)
        ->and(DB::table('commerce_entitlement_events')->count())->toBe(5);
    expect(fn () => $cases->hold($org, $actor, $grant->id, 5, 'Cannot revive'))->toThrow(ValidationException::class);
});

it('refuses stale revisions, wrong holds, other tenants and unauthenticated manager impersonation', function () {
    [$org, $buyer, $accepted] = entitlementOrderFixture('entitlement-local-scope');
    $order = $accepted->order;
    bindEntitlementAuthority($accepted, settlementFixture($accepted), windowFixture($accepted), new OrderAccessHoldSnapshot($org->id, $order->orderId, $order->lineId, 0, 0));
    $grant = app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId);
    expect($grant)->not->toBeNull();
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    $cases = app(ManageEntitlementRestrictions::class);
    expect(fn () => $cases->hold($org, $actor, $grant->id, 0, 'Unauthenticated actor'))->toThrow(HttpException::class);
    auth()->guard('web')->setUser($actor->user);
    $hold = $cases->hold($org, $actor, $grant->id, 0, 'Review');
    expect(fn () => $cases->hold($org, $actor, $grant->id, 0, 'Stale'))->toThrow(ValidationException::class)
        ->and(fn () => $cases->release($org, $actor, $grant->id, 1, $hold + 99, 'Wrong hold'))->toThrow(ValidationException::class);
    $cases->release($org, $actor, $grant->id, 1, $hold, 'Resolved');
    expect(fn () => $cases->release($org, $actor, $grant->id, 2, $hold, 'Already released'))->toThrow(ValidationException::class);
    $other = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other tenant test', 'entitlement-other', 'XOF');
    $otherActor = Membership::query()->where('organization_id', $other->id)->sole();
    auth()->guard('web')->setUser($otherActor->user);
    expect(fn () => $cases->hold($other, $otherActor, $grant->id, 2, 'Other tenant'))->toThrow(ModelNotFoundException::class)
        ->and(DB::table('commerce_entitlement_events')->count())->toBe(2);
});

it('reserves exactly one approved generation payload for the actual verified buyer, never a second output', function () {
    [$org, $actor, $offer, $old, $buyer] = DigitalOrderFixture::create('entitlement-generation');
    $kind = FulfilmentKind::Generation;
    $capability = new DigitalCapability($kind, 'test-generator', 'v1', 'Synthetic document', null, ['pdf']);
    $directory = Mockery::mock(DigitalCapabilities::class);
    $directory->shouldReceive('find')->with($org->id, $kind, 'test-generator', 'v1')->andReturn($capability);
    app()->instance(DigitalCapabilities::class, $directory);
    $draft = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, [
        'mode' => 'digital', 'fulfilment' => 'generation', 'seller_id' => $old->purchase->sellerId, 'currency' => 'XOF', 'minor_units' => 0,
        'net' => '1200', 'tax_rate' => '0', 'tax_policy' => 'Synthetic', 'terms_version' => 'test-2',
        'scope_en' => 'One generated document', 'scope_fr' => 'Un document', 'terms_en' => 'Terms', 'terms_fr' => 'Conditions',
        'effective_from' => today()->subDay()->toDateString(), 'effective_to' => today()->addDay()->toDateString(),
        'feature_key' => 'test-generator', 'capability_version' => 'v1', 'output_format' => 'pdf', 'access_window' => 'finite', 'access_days' => 30,
    ], $old->purchase->id);
    app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $draft->id);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $old->purchase->offerCode, 'XOF', today()->toDateString());
    expect($prepared?->generationQuota)->toBe(1);
    auth()->guard('web')->setUser($buyer);
    $intent = (string) Str::uuid();
    app(CommerceIntents::class)->accept($org, $buyer, $intent, $prepared->purchase->offerCode, 'XOF', $prepared->intentFingerprint(), true);
    $accepted = app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intent);
    expect($accepted)->not->toBeNull();
    $order = $accepted->order;
    bindEntitlementAuthority($accepted, settlementFixture($accepted), windowFixture($accepted, 30, false), new OrderAccessHoldSnapshot($org->id, $order->orderId, $order->lineId, 0, 0));
    $grant = app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId);
    expect($grant)->not->toBeNull();
    $requestId = (string) Str::uuid();
    $payloadId = (string) Str::uuid();
    $reserve = fn () => app(ReserveGeneration::class)->reserve($org, $buyer, $order->orderId, $requestId, $payloadId);
    expect($reserve())->toBeNull();
    $payload = new ValidatedGenerationPayload($org->id, $buyer->id, $order->orderId, $order->lineId, $payloadId, 'test-generator', 'v1', 'pdf', str_repeat('d', 64));
    $authority = Mockery::mock(GenerationPayloadAuthority::class);
    $authority->shouldReceive('lock')->with($org->id, $buyer->id, $order->orderId, $order->lineId, $payloadId)->andReturn($payload);
    app()->instance(GenerationPayloadAuthority::class, $authority);
    $first = $reserve();
    expect($first)->not->toBeNull()->and($reserve()?->id)->toBe($first?->id);
    $changed = new ValidatedGenerationPayload(...[...get_object_vars($payload), 'digest' => str_repeat('e', 64)]);
    $changedAuthority = Mockery::mock(GenerationPayloadAuthority::class);
    $changedAuthority->shouldReceive('lock')->with($org->id, $buyer->id, $order->orderId, $order->lineId, $payloadId)->andReturn($changed);
    app()->instance(GenerationPayloadAuthority::class, $changedAuthority);
    expect($reserve())->toBeNull();
    app()->instance(GenerationPayloadAuthority::class, $authority);
    expect(app(ReserveGeneration::class)->reserve($org, $buyer, $order->orderId, (string) Str::uuid(), $payloadId))->toBeNull()
        ->and(DB::table('commerce_generation_reservations')->count())->toBe(1);
    auth()->guard('web')->setUser($actor->user);
    app(ManageEntitlementRestrictions::class)->hold($org, $actor, $grant->id, 0, 'Synthetic case');
    auth()->guard('web')->setUser($buyer);
    expect($reserve())->toBeNull()->and(DB::table('commerce_generation_reservations')->count())->toBe(1);
});

it('authorizes only an existing current exact file grant for the authenticated buyer, never creates or revives one on read', function () {
    [$org, $buyer, $accepted] = entitlementOrderFixture('entitlement-active-delivery', 30);
    $order = $accepted->order;
    $settlement = settlementFixture($accepted);
    $window = windowFixture($accepted, 30, false);
    $clear = new OrderAccessHoldSnapshot($org->id, $order->orderId, $order->lineId, 0, 0);
    bindEntitlementAuthority($accepted, $settlement, $window, $clear);
    $read = app(PrivateDigitalDeliveryAuthority::class);
    expect($read->current($org, $buyer, 1))->toBeNull()
        ->and(CommerceEntitlementGrant::query()->count())->toBe(0);
    $grant = app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId);
    expect($grant)->not->toBeNull();
    // Selected witness is DB-only; actual Media rechecks both bytes and live authority separately.
    $directory = app(EligibleDigitalReleases::class);
    $metadataOnly = Mockery::mock(EligibleDigitalReleases::class);
    $metadataOnly->shouldReceive('findDatabaseMetadata')->with($org->id, $accepted->release->id)
        ->andReturnUsing(fn ($organizationId, $releaseId) => $directory->findDatabaseMetadata($organizationId, $releaseId));
    $metadataOnly->shouldNotReceive('find');
    $metadataOnly->shouldNotReceive('verifyStoredBytes');
    app()->instance(EligibleDigitalReleases::class, $metadataOnly);
    $read = app(PrivateDigitalDeliveryAuthority::class);
    $current = $read->current($org, $buyer, $grant->id);
    expect($current?->grantId)->toBe($grant->id)
        ->and($current?->buyerUserId)->toBe($buyer->id)
        ->and($current?->lineId)->toBe($order->lineId)
        ->and($current?->release->sha256)->toBe($accepted->release?->sha256)
        ->and($current?->fulfilment)->toBe(FulfilmentKind::Template);
    $other = User::factory()->create();
    auth()->guard('web')->setUser($other);
    expect($read->current($org, $buyer, $grant->id))->toBeNull()
        ->and($read->current($org, $other, $grant->id))->toBeNull();
    auth()->guard('web')->setUser($buyer);
    bindEntitlementAuthority($accepted, null, $window, $clear);
    expect(app(PrivateDigitalDeliveryAuthority::class)->current($org, $buyer, $grant->id))->toBeNull();
    bindEntitlementAuthority($accepted, settlementFixture($accepted, str_repeat('b', 64), 2), $window, $clear);
    expect(app(PrivateDigitalDeliveryAuthority::class)->current($org, $buyer, $grant->id))->toBeNull();
    bindEntitlementAuthority($accepted, $settlement, $window, null);
    expect(app(PrivateDigitalDeliveryAuthority::class)->current($org, $buyer, $grant->id))->toBeNull();
    bindEntitlementAuthority($accepted, $settlement, $window, $clear);
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    auth()->guard('web')->setUser($actor->user);
    $hold = app(ManageEntitlementRestrictions::class)->hold($org, $actor, $grant->id, 0, 'Synthetic hold');
    auth()->guard('web')->setUser($buyer);
    expect(app(PrivateDigitalDeliveryAuthority::class)->current($org, $buyer, $grant->id))->toBeNull();
    auth()->guard('web')->setUser($actor->user);
    app(ManageEntitlementRestrictions::class)->release($org, $actor, $grant->id, 1, $hold, 'Resolved synthetic hold');
    auth()->guard('web')->setUser($buyer);
    expect(app(PrivateDigitalDeliveryAuthority::class)->current($org, $buyer, $grant->id)?->grantId)->toBe($grant->id);
    $this->travel(30)->days();
    expect(app(PrivateDigitalDeliveryAuthority::class)->current($org, $buyer, $grant->id))->toBeNull();
    $this->travelBack();
    auth()->guard('web')->setUser($actor->user);
    app(WithdrawDigitalRelease::class)->handle($org, $actor, $accepted->release->id);
    auth()->guard('web')->setUser($buyer);
    expect(app(PrivateDigitalDeliveryAuthority::class)->current($org, $buyer, $grant->id))->toBeNull()
        ->and(CommerceEntitlementGrant::query()->count())->toBe(1);
});
