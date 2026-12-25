<?php

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Commerce\DigitalCapabilities;
use App\Contracts\Commerce\DigitalEntitlementIssuance;
use App\Contracts\Commerce\GenerationPayloadAuthority;
use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderAccessHoldSnapshot;
use App\Contracts\Finance\OrderSettlementAuthority;
use App\Contracts\Finance\VerifiedOrderSettlementSnapshot;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Documents\Services\Commerce\SignaturePayloads;
use Modules\Documents\Services\Commerce\SignatureRenderer;
use Modules\Finance\Models\Invoice;
use Modules\Portal\Services\Commerce\ReserveGeneration;
use Modules\Portal\Services\CommerceIntents;
use Tests\Support\Commerce\DigitalOrderFixture;

it('registers only reviewed exact signature template version and reserves actual validated encrypted payload once for current buyer', function () {
    [$org, $actor, $offer, $old, $buyer] = DigitalOrderFixture::create('signature-generation');
    $capabilities = app(DigitalCapabilities::class);
    expect($capabilities->options($org->id, FulfilmentKind::Generation))->toBe([]);
    config(['documents-commerce.reviewed_signatures' => [$org->id => ['version' => SignatureRenderer::VERSION, 'template_fingerprint' => SignatureRenderer::TEMPLATE_FINGERPRINT, 'review_reference' => 'synthetic-review-1', 'retention_minutes' => 30]]]);
    $capability = $capabilities->find($org->id, FulfilmentKind::Generation, SignatureRenderer::KEY, SignatureRenderer::VERSION);
    expect($capability?->formats)->toBe(['html'])
        ->and($capabilities->find($org->id + 1, FulfilmentKind::Generation, SignatureRenderer::KEY, SignatureRenderer::VERSION))->toBeNull()
        ->and($capabilities->find($org->id, FulfilmentKind::Premium, SignatureRenderer::KEY, SignatureRenderer::VERSION))->toBeNull();
    $draft = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, [
        'mode' => 'digital', 'fulfilment' => 'generation', 'access_window' => 'finite', 'access_days' => 30, 'seller_id' => $old->purchase->sellerId,
        'currency' => 'XOF', 'minor_units' => 0, 'net' => '1200', 'tax_rate' => '0', 'tax_policy' => 'Synthetic test', 'terms_version' => 'test-signature',
        'scope_en' => 'One signature', 'scope_fr' => 'Une signature', 'terms_en' => 'Terms', 'terms_fr' => 'Conditions',
        'effective_from' => today()->subDay()->toDateString(), 'effective_to' => today()->addDay()->toDateString(),
        'feature_key' => SignatureRenderer::KEY, 'capability_version' => SignatureRenderer::VERSION, 'output_format' => 'html',
    ], $old->purchase->id);
    app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $draft->id);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $old->purchase->offerCode, 'XOF', today()->toDateString());
    expect($prepared?->capability?->key)->toBe(SignatureRenderer::KEY);
    $this->actingAs($buyer);
    $intent = (string) Str::uuid();
    app(CommerceIntents::class)->accept($org, $buyer, $intent, $prepared->purchase->offerCode, 'XOF', $prepared->intentFingerprint(), true);
    $accepted = app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intent);
    expect($accepted)->not->toBeNull();
    $order = $accepted->order;
    $input = ['name' => 'Synthetic <Person>', 'email' => 'synthetic@example.test', 'website' => 'https://example.test/work'];
    $payloads = app(SignaturePayloads::class);
    $payloadId = (string) Str::uuid();
    $payload = $payloads->prepare($org, $buyer, $order->orderId, $payloadId, $input);
    expect($payload?->payloadId)->toBe($payloadId)
        ->and($payloads->prepare($org, $buyer, $order->orderId, $payloadId, $input)?->digest)->toBe($payload?->digest)
        ->and($payloads->prepare($org, $buyer, $order->orderId, $payloadId, [...$input, 'name' => 'Different']))->toBeNull()
        ->and(DB::table('document_signature_payloads')->where('payload_id', $payloadId)->value('private_fields'))->not->toContain('Synthetic', 'synthetic@example.test');
    expect($payloads->prepare($org, $buyer, $order->orderId, (string) Str::uuid(), [...$input, 'website' => 'javascript:alert(1)']))->toBeNull();
    $other = User::factory()->create();
    $this->actingAs($other);
    expect($payloads->prepare($org, $buyer, $order->orderId, (string) Str::uuid(), $input))->toBeNull();
    expect(DB::transaction(fn () => app(GenerationPayloadAuthority::class)->lock($org->id, $other->id, $order->orderId, $order->lineId, $payloadId)))->toBeNull();
    $this->actingAs($buyer);
    expect(DB::transaction(fn () => app(GenerationPayloadAuthority::class)->lock($org->id, $buyer->id, $order->orderId, $order->lineId + 1, $payloadId)))->toBeNull()
        ->and(DB::table('document_signature_payloads')->count())->toBe(1);
    config(['documents-commerce.reviewed_signatures' => []]);
    expect(DB::transaction(fn () => app(GenerationPayloadAuthority::class)->lock($org->id, $buyer->id, $order->orderId, $order->lineId, $payloadId)))->toBeNull();
    config(['documents-commerce.reviewed_signatures' => [$org->id => ['version' => SignatureRenderer::VERSION, 'template_fingerprint' => SignatureRenderer::TEMPLATE_FINGERPRINT, 'review_reference' => 'synthetic-review-1', 'retention_minutes' => 30]]]);
    $encrypted = DB::table('document_signature_payloads')->where('payload_id', $payloadId)->value('private_fields');
    DB::table('document_signature_payloads')->where('payload_id', $payloadId)->update(['private_fields' => 'invalid-encrypted-fixture']);
    expect(DB::transaction(fn () => app(GenerationPayloadAuthority::class)->lock($org->id, $buyer->id, $order->orderId, $order->lineId, $payloadId)))->toBeNull();
    DB::table('document_signature_payloads')->where('payload_id', $payloadId)->update(['private_fields' => $encrypted]);
    expect(app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId))->toBeNull();
    $invoice = Invoice::query()->create(['organization_id' => $org->id, 'account_id' => $order->accountId, 'legal_entity_id' => $order->sellerId,
        'reference' => 'SYNTHETIC-SIGNATURE', 'issued_on' => today(), 'due_on' => today(), 'currency' => $order->currency, 'status' => 'paid']);
    $finance = Mockery::mock(OrderSettlementAuthority::class);
    $finance->shouldReceive('lock')->with($org->id, $order->orderId)->andReturn(new VerifiedOrderSettlementSnapshot($org->id, $order->orderId, $order->lineId, $order->accountId, $order->sellerId, $invoice->id, $order->currency, $order->minorUnits, $order->total, $order->total, str_repeat('a', 64), 1, $order->acceptedAt));
    app()->instance(OrderSettlementAuthority::class, $finance);
    $holds = Mockery::mock(OrderAccessHolds::class);
    $holds->shouldReceive('lock')->with($org->id, $order->orderId)->andReturn(new OrderAccessHoldSnapshot($org->id, $order->orderId, $order->lineId, 0, 0));
    app()->instance(OrderAccessHolds::class, $holds);
    expect(app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId))->not->toBeNull();
    $requestId = (string) Str::uuid();
    $reserve = fn () => app(ReserveGeneration::class)->reserve($org, $buyer, $order->orderId, $requestId, $payloadId);
    $reservation = $reserve();
    expect($reservation)->not->toBeNull()
        ->and($reserve()?->id)->toBe($reservation?->id)
        ->and(app(ReserveGeneration::class)->reserve($org, $buyer, $order->orderId, (string) Str::uuid(), $payloadId))->toBeNull();
    $this->travel(30)->minutes();
    expect($reserve())->toBeNull();
    $this->artisan('commerce:purge-signature-payloads')->assertSuccessful();
    expect(DB::table('document_signature_payloads')->where('payload_id', $payloadId)->value('private_fields'))->toBeNull()
        ->and(DB::table('commerce_generation_reservations')->count())->toBe(1);
});
