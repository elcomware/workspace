<?php

use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Commerce\DigitalEntitlementIssuance;
use App\Contracts\Commerce\GeneratedOutputAccess;
use App\Contracts\Commerce\GenerationDispatch;
use App\Contracts\Commerce\GenerationGrantAccess;
use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderAccessHoldSnapshot;
use App\Contracts\Finance\OrderSettlementAuthority;
use App\Contracts\Finance\VerifiedOrderSettlementSnapshot;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Models\Membership;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Documents\Services\Commerce\SignatureRenderer;
use Modules\Finance\Models\Invoice;
use Modules\Portal\Jobs\GenerateReservedOutputJob;
use Modules\Portal\Services\Commerce\GenerateReservedOutput;
use Modules\Portal\Services\Commerce\ManageEntitlementRestrictions;
use Modules\Portal\Services\CommerceIntents;
use Tests\Support\Commerce\DigitalOrderFixture;

function actualGenerationPortalGrant(): array
{
    [$org, $actor, $offer, $old, $buyer] = DigitalOrderFixture::create('generation-portal');
    config(['app.public_site_organization' => $org->slug, 'workspace.commerce_generation_dispatch' => false,
        'commerce-generation-results.enabled' => false, 'queue.default' => 'database',
        'documents-commerce.reviewed_signatures' => [$org->id => ['version' => SignatureRenderer::VERSION,
            'template_fingerprint' => SignatureRenderer::TEMPLATE_FINGERPRINT, 'review_reference' => 'synthetic-reviewed-signature', 'retention_minutes' => 30]]]);
    $draft = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, [
        'mode' => 'digital', 'fulfilment' => 'generation', 'access_window' => 'finite', 'access_days' => 30,
        'seller_id' => $old->purchase->sellerId, 'currency' => 'XOF', 'minor_units' => 0, 'net' => '1200', 'tax_rate' => '0',
        'tax_policy' => 'Synthetic test', 'terms_version' => 'signature-1', 'scope_en' => 'One signature', 'scope_fr' => 'Une signature',
        'terms_en' => 'Terms', 'terms_fr' => 'Conditions', 'effective_from' => today()->subDay()->toDateString(),
        'effective_to' => today()->addDay()->toDateString(), 'feature_key' => SignatureRenderer::KEY,
        'capability_version' => SignatureRenderer::VERSION, 'output_format' => 'html',
    ], $old->purchase->id);
    app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $draft->id);
    $prepared = app(PreparedDigitalOffers::class)->find($org->id, $old->purchase->offerCode, 'XOF', today()->toDateString());
    auth()->guard('web')->setUser($buyer);
    $intent = (string) Str::uuid();
    app(CommerceIntents::class)->accept($org, $buyer, $intent, $prepared->purchase->offerCode, 'XOF', $prepared->intentFingerprint(), true);
    $accepted = app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intent);
    if ($accepted === null) {
        throw new LogicException('Synthetic accepted generation order missing.');
    }
    $order = $accepted->order;
    $invoice = Invoice::query()->create(['organization_id' => $org->id, 'account_id' => $order->accountId, 'legal_entity_id' => $order->sellerId,
        'reference' => 'SYNTHETIC-GENERATION', 'issued_on' => today()->toDateString(), 'due_on' => today()->toDateString(), 'currency' => $order->currency, 'status' => 'paid']);
    // Explicit synthetic Finance witness, not a live payment or provider result.
    $settlement = new VerifiedOrderSettlementSnapshot($org->id, $order->orderId, $order->lineId, $order->accountId, $order->sellerId, $invoice->id,
        $order->currency, $order->minorUnits, $order->total, $order->total, str_repeat('a', 64), 1, $order->acceptedAt);
    $finance = Mockery::mock(OrderSettlementAuthority::class);
    $finance->shouldReceive('lock')->with($org->id, $order->orderId)->andReturn($settlement);
    app()->instance(OrderSettlementAuthority::class, $finance);
    $holds = Mockery::mock(OrderAccessHolds::class);
    $holds->shouldReceive('lock')->with($org->id, $order->orderId)->andReturn(new OrderAccessHoldSnapshot($org->id, $order->orderId, $order->lineId, 0, 0));
    app()->instance(OrderAccessHolds::class, $holds);
    $grant = app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId);
    if ($grant === null) {
        throw new LogicException('Synthetic exact generation grant missing.');
    }

    return [$org, $buyer, $grant, $accepted];
}

it('shows an honest retained generation list and gates current input admission', function () {
    [$org, $buyer, $grant, $accepted] = actualGenerationPortalGrant();
    $url = '/portal/commerce/generations';
    $this->withoutVite()->actingAs($buyer)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('portal/commerce-generations')
        ->has('generations', 1)->where('generations.0.phase', 'not_submitted')->where('generations.0.reference', $accepted->order->reference)
        ->missing('generations.0.payloadId')->missing('generations.0.outputId')->missing('generations.0.buyerUserId')->where('selected', null));
    $this->get($url.'?grant='.$grant->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.submitUrl', null)->where('selected.resultUrl', null));
    $this->postJson($url.'/'.$grant->id, ['review' => 'wrong', 'fields' => ['name' => 'Synthetic']])->assertUnprocessable();
    expect(DB::table('document_signature_payloads')->count())->toBe(0);
    $this->get('/portal/commerce/downloads')->assertOk()->assertInertia(fn (Assert $page) => $page->has('downloads', 0));
    config(['workspace.commerce_generation_dispatch' => true]);
    $this->get($url.'?grant='.$grant->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.submitUrl', $url.'/'.$grant->id)->has('selected.reviewHandle'));
    $handle = session()->get('commerce.generation.review')['handle'];
    $buyer->forceFill(['email_verified_at' => now()->subMinute()])->save();
    $this->actingAs($buyer)->postJson($url.'/'.$grant->id, ['review' => $handle, 'fields' => ['name' => 'Synthetic', 'email' => 'synthetic@example.test']])->assertUnprocessable();
    expect(DB::table('document_signature_payloads')->count())->toBe(0);
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->has('generations', 0));
});

it('accepts actual validated buyer input once, queues the canonically reserved output and downloads only exact authorized completed private HTML', function () {
    [$org, $buyer, $grant] = actualGenerationPortalGrant();
    config(['workspace.commerce_generation_dispatch' => true]);
    Queue::fake();
    $url = '/portal/commerce/generations';
    $this->withoutVite()->actingAs($buyer)->get($url.'?grant='.$grant->id)->assertOk();
    $handle = session()->get('commerce.generation.review')['handle'];
    $fields = ['name' => 'Synthetic <Person>', 'organization' => 'Synthetic Studio', 'title' => 'Designer', 'email' => 'synthetic@example.test', 'website' => 'https://example.test/work'];
    $this->postJson($url.'/'.$grant->id, ['review' => $handle, 'fields' => [...$fields, 'html' => '<b>Not allowed</b>']])->assertUnprocessable();
    expect(DB::table('document_signature_payloads')->count())->toBe(0)->and(session()->get('_old_input'))->toBeNull();
    $this->postJson($url.'/'.$grant->id, ['review' => $handle, 'fields' => $fields])->assertOk();
    expect(DB::table('commerce_generation_reservations')->count())->toBe(1)
        ->and(DB::table('document_signature_payloads')->count())->toBe(1)
        ->and(DB::table('document_signature_payloads')->value('private_fields'))->not->toContain('Synthetic');
    Queue::assertPushed(GenerateReservedOutputJob::class, 1);
    $this->postJson($url.'/'.$grant->id, ['review' => $handle, 'fields' => $fields])->assertUnprocessable();
    $this->get($url.'?grant='.$grant->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.phase', 'reserved')->where('selected.resultUrl', null)->where('selected.submitUrl', null));
    $this->getJson('/portal/documents?kind=generated')->assertOk()->assertJsonCount(0, 'rows');
    $reservation = (int) DB::table('commerce_generation_reservations')->value('id');
    // Execute exactly the queued job's real worker entry without browser authentication.
    auth()->guard('web')->logout();
    (new GenerateReservedOutputJob($org->id, $reservation))->handle(app(GenerateReservedOutput::class));
    expect(DB::table('commerce_generation_outputs')->count())->toBe(1)->and(DB::table('commerce_generation_attempts')->value('phase'))->toBe('completed');
    $this->actingAs($buyer)->get($url.'?grant='.$grant->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.phase', 'completed')
        ->where('selected.resultUrl', null)->missing('selected.bytes')->missing('selected.sha256')->missing('selected.outputId'));
    $this->post($url.'/'.$grant->id.'/result')->assertNotFound();
    $documentUrl = '/portal/documents?kind=generated';
    $this->getJson($documentUrl)->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.id', $grant->id)
        ->assertJsonPath('rows.0.kind', 'generated')->assertJsonPath('generationResultUrl', null)
        ->assertJsonMissingPath('rows.0.encrypted_bytes');
    config(['commerce-generation-results.enabled' => true]);
    $this->getJson($documentUrl)->assertOk()->assertJsonPath('generationResultUrl', $url.'/'.$grant->id.'/result');
    $this->getJson($documentUrl.'&search=not-a-matching-document')->assertOk()->assertJsonCount(0, 'rows');
    $this->actingAs(User::factory()->create())->getJson($documentUrl)->assertOk()->assertJsonCount(0, 'rows');
    $this->actingAs($buyer);
    $this->get($url.'?grant='.$grant->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.resultUrl', $url.'/'.$grant->id.'/result')->where('selected.submitUrl', null));
    $result = $this->post($url.'/'.$grant->id.'/result')->assertOk()->assertHeader('Content-Type', 'application/octet-stream')->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('Content-Disposition', 'attachment; filename="signature.html"')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($result->getContent())->toContain('Synthetic &lt;Person&gt;')->not->toContain('Synthetic <Person>');
    expect(hash('sha256', $result->getContent()))->toBe(DB::table('commerce_generation_outputs')->value('sha256'));
    $this->actingAs(User::factory()->create())->post($url.'/'.$grant->id.'/result')->assertNotFound();
    $actor = Membership::query()->where('organization_id', $org->id)->sole();
    $this->actingAs($actor->user);
    app(ManageEntitlementRestrictions::class)->hold($org, $actor, $grant->id, 0, 'Synthetic review');
    $this->actingAs($buyer)->post($url.'/'.$grant->id.'/result')->assertNotFound();
    expect(DB::table('commerce_generation_outputs')->count())->toBe(1);
    $this->travelTo(CarbonImmutable::parse((string) DB::table('commerce_generation_outputs')->value('expires_at'))->addSecond());
    $this->getJson($documentUrl)->assertOk()->assertJsonCount(0, 'rows');
    $this->travelBack();
    $buyer->forceFill(['email_verified_at' => now()->subMinute()])->save();
    $this->actingAs($buyer)->getJson($documentUrl)->assertOk()->assertJsonCount(0, 'rows');
});

it('does not resolve current grant or decrypt result during the unselected retained list', function () {
    [$org, $buyer] = actualGenerationPortalGrant();
    config(['workspace.commerce_generation_dispatch' => true, 'commerce-generation-results.enabled' => true]);
    $grant = Mockery::mock(GenerationGrantAccess::class);
    $grant->shouldReceive('current')->never();
    app()->instance(GenerationGrantAccess::class, $grant);
    $result = Mockery::mock(GeneratedOutputAccess::class);
    $result->shouldReceive('current')->never();
    app()->instance(GeneratedOutputAccess::class, $result);
    $this->withoutVite()->actingAs($buyer)->get('/portal/commerce/generations')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('generations', 1)->where('selected', null));
});

it('retains one honest reservation without a second input action if queue admission fails', function () {
    [$org, $buyer, $grant] = actualGenerationPortalGrant();
    $dispatch = Mockery::mock(GenerationDispatch::class);
    $dispatch->shouldReceive('available')->andReturnTrue();
    $dispatch->shouldReceive('request')->once()->andReturnFalse();
    app()->instance(GenerationDispatch::class, $dispatch);
    $url = '/portal/commerce/generations';
    $this->withoutVite()->actingAs($buyer)->get($url.'?grant='.$grant->id)->assertOk();
    $handle = session()->get('commerce.generation.review')['handle'];
    $this->postJson($url.'/'.$grant->id, ['review' => $handle, 'fields' => ['name' => 'Synthetic', 'email' => 'synthetic@example.test']])->assertOk();
    $this->get($url.'?grant='.$grant->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.phase', 'reserved')->where('selected.submitUrl', null)->where('selected.resultUrl', null));
    $this->postJson($url.'/'.$grant->id, ['review' => $handle, 'fields' => ['name' => 'Synthetic', 'email' => 'synthetic@example.test']])->assertUnprocessable();
    expect(DB::table('commerce_generation_reservations')->count())->toBe(1)
        ->and(DB::table('commerce_generation_outputs')->count())->toBe(0)
        ->and(DB::table('audit_events')->where('action', 'commerce.generation.dispatch_not_queued')->count())->toBe(1);
});
