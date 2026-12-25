<?php

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Commerce\DigitalCapabilities;
use App\Contracts\Commerce\DigitalEntitlementIssuance;
use App\Contracts\Commerce\GeneratedOutputAccess;
use App\Contracts\Commerce\GenerationDispatch;
use App\Contracts\Commerce\GenerationInputPreparation;
use App\Contracts\Commerce\GenerationOutputRenderer;
use App\Contracts\Commerce\GenerationPayloadAuthority;
use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderAccessHoldSnapshot;
use App\Contracts\Finance\OrderSettlementAuthority;
use App\Contracts\Finance\VerifiedOrderSettlementSnapshot;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Documents\Services\Commerce\LetterheadRenderer;
use Modules\Documents\Services\Commerce\SignatureFields;
use Modules\Documents\Services\Commerce\SignatureRenderer;
use Modules\Finance\Models\Invoice;
use Modules\Portal\Jobs\GenerateReservedOutputJob;
use Modules\Portal\Services\Commerce\GenerateReservedOutput;
use Modules\Portal\Services\Commerce\ManageEntitlementRestrictions;
use Modules\Portal\Services\Commerce\ReserveGeneration;
use Modules\Portal\Services\CommerceIntents;
use Tests\Support\Commerce\DigitalOrderFixture;

it('registers only reviewed exact template version and reserves actual validated encrypted payload once for current buyer', function (string $scenario, bool $letterhead) {
    $key = $letterhead ? LetterheadRenderer::KEY : SignatureRenderer::KEY;
    $version = $letterhead ? LetterheadRenderer::VERSION : SignatureRenderer::VERSION;
    $fingerprint = $letterhead ? LetterheadRenderer::TEMPLATE_FINGERPRINT : SignatureRenderer::TEMPLATE_FINGERPRINT;
    $configuration = $letterhead ? 'documents-commerce.reviewed_letterheads' : 'documents-commerce.reviewed_signatures';
    $otherKey = $letterhead ? SignatureRenderer::KEY : LetterheadRenderer::KEY;
    $otherVersion = $letterhead ? SignatureRenderer::VERSION : LetterheadRenderer::VERSION;
    [$org, $actor, $offer, $old, $buyer] = DigitalOrderFixture::create('signature-generation-'.$scenario);
    $capabilities = app(DigitalCapabilities::class);
    expect($capabilities->options($org->id, FulfilmentKind::Generation))->toBe([]);
    config([$configuration => [$org->id => ['version' => $version, 'template_fingerprint' => $fingerprint, 'review_reference' => 'synthetic-review-1', 'retention_minutes' => 30]]]);
    $capability = $capabilities->find($org->id, FulfilmentKind::Generation, $key, $version);
    expect($capability?->formats)->toBe(['html'])
        ->and($capabilities->find($org->id + 1, FulfilmentKind::Generation, $key, $version))->toBeNull()
        ->and($capabilities->find($org->id, FulfilmentKind::Premium, $key, $version))->toBeNull()
        ->and($capabilities->find($org->id, FulfilmentKind::Generation, $otherKey, $otherVersion))->toBeNull()
        ->and($capabilities->find($org->id, FulfilmentKind::Generation, $key, $otherVersion))->toBeNull();
    $draft = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, [
        'mode' => 'digital', 'fulfilment' => 'generation', 'access_window' => 'finite', 'access_days' => 30, 'seller_id' => $old->purchase->sellerId,
        'currency' => 'XOF', 'minor_units' => 0, 'net' => '1200', 'tax_rate' => '0', 'tax_policy' => 'Synthetic test', 'terms_version' => 'test-signature',
        'scope_en' => $letterhead ? 'One printable letterhead' : 'One signature', 'scope_fr' => $letterhead ? 'Un papier à en-tête' : 'Une signature', 'terms_en' => 'Terms', 'terms_fr' => 'Conditions',
        'effective_from' => today()->subDay()->toDateString(), 'effective_to' => today()->addDay()->toDateString(),
        'feature_key' => $key, 'capability_version' => $version, 'output_format' => 'html',
    ], $old->purchase->id);
    app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $draft->id);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $old->purchase->offerCode, 'XOF', today()->toDateString());
    expect($prepared?->capability?->key)->toBe($key);
    $this->actingAs($buyer);
    $intent = (string) Str::uuid();
    app(CommerceIntents::class)->accept($org, $buyer, $intent, $prepared->purchase->offerCode, 'XOF', $prepared->intentFingerprint(), true);
    $accepted = app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intent);
    expect($accepted)->not->toBeNull();
    $order = $accepted->order;
    $input = $letterhead
        ? ['organization' => 'Synthetic <Studio>', 'tagline' => 'For how you work', 'address' => '1 Synthetic Street', 'email' => 'synthetic@example.test', 'website' => 'https://example.test/work']
        : ['name' => 'Synthetic <Person>', 'email' => 'synthetic@example.test', 'website' => 'https://example.test/work'];
    $differentField = $letterhead ? 'organization' : 'name';
    $payloads = app(GenerationInputPreparation::class);
    $payloadId = (string) Str::uuid();
    $payload = $payloads->prepare($org, $buyer, $order->orderId, $payloadId, $input);
    expect($payload?->payloadId)->toBe($payloadId)
        ->and($payloads->prepare($org, $buyer, $order->orderId, $payloadId, $input)?->digest)->toBe($payload?->digest)
        ->and($payloads->prepare($org, $buyer, $order->orderId, $payloadId, [...$input, $differentField => 'Different']))->toBeNull()
        ->and(DB::table('document_signature_payloads')->where('payload_id', $payloadId)->value('private_fields'))->not->toContain('Synthetic', 'synthetic@example.test');
    expect($payloads->prepare($org, $buyer, $order->orderId, (string) Str::uuid(), [...$input, 'website' => 'javascript:alert(1)']))->toBeNull()
        ->and($payloads->prepare($org, $buyer, $order->orderId, (string) Str::uuid(), [...$input, ($letterhead ? 'name' : 'tagline') => 'Cross-template']))->toBeNull();
    if (! $letterhead) {
        // Previously retained signature digest must remain byte-identical when the registry expands.
        $appKey = config('app.key');
        $appKey = str_starts_with($appKey, 'base64:') ? base64_decode(substr($appKey, 7), true) : $appKey;
        $legacyKey = hash_hmac('sha256', 'elcomware-commerce-signature-payload-v1', $appKey, true);
        $legacyDigest = hash_hmac('sha256', json_encode([$org->id, $buyer->id, $order->orderId, $order->lineId, $accepted->snapshotDigest,
            $payloadId, SignatureRenderer::KEY, SignatureRenderer::VERSION, SignatureRenderer::FORMAT, SignatureRenderer::TEMPLATE_FINGERPRINT, 'synthetic-review-1', SignatureFields::parse($input)->facts()], JSON_THROW_ON_ERROR), $legacyKey);
        expect($payload->digest)->toBe($legacyDigest);
    }
    $other = User::factory()->create();
    $this->actingAs($other);
    expect($payloads->prepare($org, $buyer, $order->orderId, (string) Str::uuid(), $input))->toBeNull();
    expect(DB::transaction(fn () => app(GenerationPayloadAuthority::class)->lock($org->id, $other->id, $order->orderId, $order->lineId, $payloadId)))->toBeNull();
    $this->actingAs($buyer);
    expect(DB::transaction(fn () => app(GenerationPayloadAuthority::class)->lock($org->id, $buyer->id, $order->orderId, $order->lineId + 1, $payloadId)))->toBeNull()
        ->and(DB::table('document_signature_payloads')->count())->toBe(1);
    config([$configuration => []]);
    expect(DB::transaction(fn () => app(GenerationPayloadAuthority::class)->lock($org->id, $buyer->id, $order->orderId, $order->lineId, $payloadId)))->toBeNull();
    config([$configuration => [$org->id => ['version' => $version, 'template_fingerprint' => $fingerprint, 'review_reference' => 'synthetic-review-1', 'retention_minutes' => 30]]]);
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
    $activeHolds = 0;
    $holds = Mockery::mock(OrderAccessHolds::class);
    $holds->shouldReceive('lock')->with($org->id, $order->orderId)->andReturnUsing(function () use ($org, $order, &$activeHolds) {
        return new OrderAccessHoldSnapshot($org->id, $order->orderId, $order->lineId, $activeHolds, $activeHolds);
    });
    app()->instance(OrderAccessHolds::class, $holds);
    expect(app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId))->not->toBeNull();
    $requestId = (string) Str::uuid();
    $reserve = fn () => app(ReserveGeneration::class)->reserve($org, $buyer, $order->orderId, $requestId, $payloadId);
    $reservation = $reserve();
    expect($reservation)->not->toBeNull()
        ->and($reserve()?->id)->toBe($reservation?->id)
        ->and(app(ReserveGeneration::class)->reserve($org, $buyer, $order->orderId, (string) Str::uuid(), $payloadId))->toBeNull();
    if ($scenario === 'success') {
        Queue::fake();
        $dispatch = app(GenerationDispatch::class);
        expect($dispatch->available())->toBeFalse()->and($dispatch->request($org, $buyer, $reservation->id))->toBeFalse();
        $job = new GenerateReservedOutputJob($org->id, $reservation->id);
        $job->handle(app(GenerateReservedOutput::class));
        expect(DB::table('commerce_generation_attempts')->count())->toBe(0);
        config(['workspace.commerce_generation_dispatch' => true, 'queue.default' => 'sync']);
        expect($dispatch->available())->toBeFalse();
        config(['queue.default' => 'database']);
        expect($dispatch->available())->toBeTrue()->and($dispatch->request($org, $buyer, $reservation->id))->toBeTrue();
        Queue::assertPushed(GenerateReservedOutputJob::class, fn ($job) => $job->organizationId === $org->id
            && $job->reservationId === $reservation->id && $job->afterCommit === true);
        // A server worker uses the actual durable reservation, never a forged browser identity.
        $this->actingAs($actor->user);
        $hold = app(ManageEntitlementRestrictions::class)->hold($org, $actor, $reservation->grantId, 0, 'Synthetic hold before generation');
        auth()->guard('web')->logout();
        $job->handle(app(GenerateReservedOutput::class));
        expect(DB::table('commerce_generation_outputs')->count())->toBe(0)
            ->and(DB::table('commerce_generation_attempts')->count())->toBe(0);
        $this->actingAs($actor->user);
        app(ManageEntitlementRestrictions::class)->release($org, $actor, $reservation->grantId, 1, $hold, 'Synthetic release');
        auth()->guard('web')->logout();
        $job->handle(app(GenerateReservedOutput::class));
        $completed = app(GenerateReservedOutput::class)->handle($org, $reservation->id);
        expect($completed)->not->toBeNull()
            ->and(app(GenerateReservedOutput::class)->handle($org, $reservation->id)?->id)->toBe($completed?->id)
            ->and(DB::table('commerce_generation_outputs')->count())->toBe(1)
            ->and(DB::table('commerce_generation_attempts')->where('reservation_id', $reservation->id)->value('phase'))->toBe('completed');
        $output = DB::table('commerce_generation_outputs')->sole();
        $bytes = app(Encrypter::class)->decrypt($output->encrypted_bytes, false);
        expect($output->encrypted_bytes)->not->toContain('Synthetic', 'synthetic@example.test')
            ->and($bytes)->toContain(...($letterhead ? ['Synthetic &lt;Studio&gt;', 'synthetic@example.test', '@page{size:A4;margin:0}'] : ['Synthetic &lt;Person&gt;', 'mailto:synthetic@example.test']))
            ->and(hash('sha256', $bytes))->toBe($output->sha256)
            ->and(strlen($bytes))->toBe((int) $output->byte_count);
        $access = app(GeneratedOutputAccess::class);
        expect($access->current($org, $buyer, $output->id))->toBeNull();
        $this->actingAs($other);
        expect($access->current($org, $other, $output->id))->toBeNull();
        $this->actingAs($buyer);
        expect($access->current($org, $buyer, $output->id)?->bytes)->toBe($bytes)
            ->and($dispatch->request($org, $buyer, $reservation->id))->toBeFalse();
        DB::table('commerce_generation_outputs')->where('id', $output->id)->update(['sha256' => str_repeat('f', 64)]);
        expect($access->current($org, $buyer, $output->id))->toBeNull();
        DB::table('commerce_generation_outputs')->where('id', $output->id)->update(['sha256' => $output->sha256]);
        $this->actingAs($actor->user);
        $postHold = app(ManageEntitlementRestrictions::class)->hold($org, $actor, $reservation->grantId, 2, 'Synthetic post-output hold');
        $this->actingAs($buyer);
        expect($access->current($org, $buyer, $output->id))->toBeNull();
        $this->actingAs($actor->user);
        app(ManageEntitlementRestrictions::class)->release($org, $actor, $reservation->grantId, 3, $postHold, 'Synthetic post-output release');
    } elseif ($scenario === 'changed') {
        $realRenderer = app(GenerationOutputRenderer::class);
        $renderer = Mockery::mock(GenerationOutputRenderer::class);
        $renderer->shouldReceive('render')->andReturnUsing(function ($orgId, $reservationId, $executionId) use ($realRenderer, &$activeHolds) {
            $bytes = $realRenderer->render($orgId, $reservationId, $executionId);
            $activeHolds = 1;

            return $bytes;
        });
        $renderer->shouldNotReceive('stillValid');
        app()->instance(GenerationOutputRenderer::class, $renderer);
        auth()->guard('web')->logout();
        expect(app(GenerateReservedOutput::class)->handle($org, $reservation->id))->toBeNull()
            ->and(DB::table('commerce_generation_outputs')->count())->toBe(0)
            ->and(DB::table('commerce_generation_attempts')->where('reservation_id', $reservation->id)->value('phase'))->toBe('confirmed_no_output');
        $activeHolds = 0;
        app()->instance(GenerationOutputRenderer::class, $realRenderer);
        expect(app(GenerateReservedOutput::class)->handle($org, $reservation->id))->toBeNull();
    } else {
        DB::table('commerce_generation_attempts')->insert(['organization_id' => $org->id, 'grant_id' => $reservation->grantId, 'reservation_id' => $reservation->id,
            'execution_id' => (string) Str::uuid(), 'phase' => 'running', 'started_at' => now()->subMinutes(6)]);
        auth()->guard('web')->logout();
        $activeHolds = 1;
        $this->artisan('commerce:mark-stale-generation-attempts')->assertSuccessful();
        expect(DB::table('commerce_generation_attempts')->where('reservation_id', $reservation->id)->value('phase'))->toBe('uncertain');
        $activeHolds = 0;
        expect(app(GenerateReservedOutput::class)->handle($org, $reservation->id))->toBeNull()
            ->and(DB::table('commerce_generation_outputs')->count())->toBe(0)
            ->and(DB::table('commerce_generation_attempts')->where('reservation_id', $reservation->id)->value('phase'))->toBe('uncertain');
    }
    $this->actingAs($buyer);
    $this->travel(30)->minutes();
    expect($reserve())->toBeNull();
    $this->artisan('commerce:purge-signature-payloads')->assertSuccessful();
    expect(DB::table('document_signature_payloads')->where('payload_id', $payloadId)->value('private_fields'))->toBeNull()
        ->and(DB::table('commerce_generation_reservations')->count())->toBe(1);
    if ($scenario === 'success') {
        // Transient input has been purged, but exact current completed output remains available.
        expect(app(GeneratedOutputAccess::class)->current($org, $buyer, (int) $output->id)?->bytes)->toBe($bytes);
        $this->travel(30)->days();
        expect(app(GeneratedOutputAccess::class)->current($org, $buyer, (int) $output->id))->toBeNull();
        $this->artisan('commerce:purge-generated-outputs')->assertSuccessful();
        expect(DB::table('commerce_generation_outputs')->sole()->encrypted_bytes)->toBeNull();
    }
})->with([
    'signature success' => ['success', false],
    'signature changed' => ['changed', false],
    'signature stale' => ['stale', false],
    'letterhead success' => ['success', true],
    'letterhead changed' => ['changed', true],
    'letterhead stale' => ['stale', true],
]);
