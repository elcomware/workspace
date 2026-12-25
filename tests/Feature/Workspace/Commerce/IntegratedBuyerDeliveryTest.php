<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Commerce\CheckoutConfirmation;
use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\CheckoutIdentity;
use App\Contracts\Commerce\CheckoutRequest;
use App\Contracts\Commerce\CheckoutSession;
use App\Contracts\Commerce\CheckoutStatus;
use App\Contracts\Commerce\DigitalEntitlementIssuance;
use App\Contracts\Commerce\HostedCheckout;
use App\Contracts\Commerce\HostedCheckoutResolver;
use App\Contracts\Finance\OrderSettlementAuthority;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Documents\Services\Commerce\LetterheadRenderer;
use Modules\Documents\Services\Commerce\SignatureRenderer;
use Modules\Finance\Actions\CreateReviewedOrderInvoice;
use Modules\Finance\Actions\DispatchHostedCheckout;
use Modules\Finance\Actions\PrepareHostedCheckoutRelease;
use Modules\Finance\Actions\ProcessHostedCheckoutCapture;
use Modules\Finance\Actions\ReserveHostedCheckout;
use Modules\Finance\Services\CheckoutReadinessState;
use Modules\Finance\Services\ProviderCaptureCompletion;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Portal\Jobs\GenerateReservedOutputJob;
use Modules\Portal\Services\Commerce\GenerateReservedOutput;
use Modules\Portal\Services\CommerceIntents;
use Tests\Support\Commerce\DigitalOrderFixture;
use Tests\Support\Commerce\HostedCheckoutFileFixture;
use Tests\TestCase;

/** Actual Finance capture/posting/settlement and Portal delivery; only provider transport is synthetic. */
final class IntegratedBuyerDeliveryTest extends TestCase
{
    use DatabaseTruncation, HostedCheckoutFileFixture;

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->truncateDatabaseTables();
        }
        parent::tearDown();
    }

    private function capture($org, $buyer, $order, $reservation): void
    {
        $context = new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'sandbox');
        $identity = new CheckoutIdentity($context->provider, $context->merchant, $context->mode, 'synthetic-purchaser-'.$reservation->id);
        $creator = $this->mock(HostedCheckout::class, function ($mock) use ($context, $identity): void {
            $mock->shouldReceive('contextForCurrency')->with('XOF')->andReturn($context);
            $mock->shouldReceive('create')->once()->andReturn(new CheckoutSession($identity, 'https://checkout.example.test/session'));
            $mock->shouldNotReceive('confirm', 'confirmEvidence', 'notificationIdentity');
        });
        $this->useHostedCheckout($creator);
        $this->actingAs($buyer);
        expect(app(DispatchHostedCheckout::class)->handle($org, $buyer, $order->orderId))->not->toBeNull();
        expect(app(DispatchHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        expect(app(OrderSettlementAuthority::class)->find($org->id, $order->orderId))->toBeNull();
        $reader = $this->mock(HostedCheckout::class, function ($mock) use ($reservation, $identity): void {
            $mock->shouldReceive('confirmEvidence')->once()->andReturnUsing(function (CheckoutRequest $request, CheckoutIdentity $pinned) use ($reservation, $identity): CheckoutConfirmation {
                expect(DB::transactionLevel())->toBe(0)->and($pinned)->toEqual($identity)
                    ->and($request->reference)->toBe($reservation->reference)->and($request->amountMinor)->toBe(1350);

                return new CheckoutConfirmation(CheckoutStatus::Completed, $pinned, $request->reference, $request->amountMinor, $request->currency, 'session_full_capture', null, null);
            });
            $mock->shouldNotReceive('create', 'confirm', 'contextForCurrency', 'notificationIdentity');
        });
        $this->mock(HostedCheckoutResolver::class, function ($mock) use ($reader): void {
            $mock->shouldNotReceive('selected');
            $mock->shouldReceive('forProvider')->once()->with('synthetic-provider')->andReturn($reader);
        });
        config(['finance-hosted-checkout.confirmation_enabled' => true, 'finance-provider-capture.automatic_finalize' => true]);
        expect(app(ProcessHostedCheckoutCapture::class)->handle($org->id, $reservation->id))->toBe(ProviderCaptureCompletion::Fulfilled);
        expect(app(ProcessHostedCheckoutCapture::class)->handle($org->id, $reservation->id))->toBe(ProviderCaptureCompletion::Fulfilled);
        $settlement = app(OrderSettlementAuthority::class)->find($org->id, $order->orderId);
        expect($settlement?->verifiedAmount)->toBe('1350.0000')->and($settlement?->orderId)->toBe($order->orderId);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('provider_capture_postings', 1);
        $this->assertDatabaseCount('commerce_entitlement_grants', 1);
        Http::assertNothingSent();
    }

    public function test_actual_provider_capture_then_own_private_file_download(): void
    {
        [$org, $buyer, $order, $reservation] = $this->fileFixture('integrated-file');
        config(['app.public_site_organization' => $org->slug, 'commerce-delivery.enabled' => true]);
        $this->withoutVite()->actingAs($buyer)->get('/portal/commerce/downloads')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('downloads', 0));
        expect(app(PrepareHostedCheckoutRelease::class)->handle($org, $buyer, $order->orderId))->toBe(CheckoutReadinessState::Ready);
        $this->capture($org, $buyer, $order, $reservation);
        $grant = app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId);
        $this->assertNotNull($grant);
        $this->actingAs($buyer)->get('/portal/commerce/downloads?grant='.$grant->id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('downloads', 1)->where('selected.available', true));
        $response = $this->post('/portal/commerce/downloads/'.$grant->id)->assertOk();
        expect($response->streamedContent())->toBe('Synthetic purchased file');
        $this->actingAs(User::factory()->create())->post('/portal/commerce/downloads/'.$grant->id)->assertNotFound();
    }

    public function test_actual_provider_capture_then_one_use_generation_queue_and_private_result(): void
    {
        $this->verifyGenerationPurchase(false);
    }

    public function test_actual_provider_capture_then_one_use_letterhead_and_private_a4_html(): void
    {
        $this->verifyGenerationPurchase(true);
    }

    private function verifyGenerationPurchase(bool $letterhead): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Actual provider capture requires PostgreSQL authority.');
        }
        Http::fake();
        Http::preventStrayRequests();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10)->startOfDay());
        [$org, $actor, $offer, $old, $buyer] = DigitalOrderFixture::create($letterhead ? 'integrated-letterhead' : 'integrated-generation', true, '12.5');
        $renderer = $letterhead ? LetterheadRenderer::class : SignatureRenderer::class;
        $kind = $letterhead ? 'letterhead' : 'signature';
        config(['app.public_site_organization' => $org->slug,
            ($letterhead ? 'documents-commerce.reviewed_letterheads' : 'documents-commerce.reviewed_signatures') => [$org->id => ['version' => $renderer::VERSION, 'template_fingerprint' => $renderer::TEMPLATE_FINGERPRINT, 'review_reference' => 'synthetic-integrated-review', 'retention_minutes' => 30]]]);
        $draft = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, [
            'mode' => 'digital', 'fulfilment' => 'generation', 'access_window' => 'finite', 'access_days' => 30,
            'seller_id' => $old->purchase->sellerId, 'currency' => 'XOF', 'minor_units' => 0, 'net' => '1200', 'tax_rate' => '12.5',
            'tax_policy' => 'Synthetic test only', 'terms_version' => $kind.'-integrated', 'scope_en' => $letterhead ? 'One letterhead' : 'One signature', 'scope_fr' => $letterhead ? 'Un papier à en-tête' : 'Une signature',
            'terms_en' => 'Terms', 'terms_fr' => 'Conditions', 'effective_from' => today()->subDay()->toDateString(), 'effective_to' => today()->addDay()->toDateString(),
            'feature_key' => $renderer::KEY, 'capability_version' => $renderer::VERSION, 'output_format' => 'html',
        ], $old->purchase->id);
        app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $draft->id);
        $prepared = app(PreparedDigitalOffers::class)->find($org->id, $old->purchase->offerCode, 'XOF', today()->toDateString());
        $this->assertNotNull($prepared);
        $this->actingAs($buyer);
        $intent = (string) Str::uuid();
        app(CommerceIntents::class)->accept($org, $buyer, $intent, $prepared->purchase->offerCode, 'XOF', $prepared->intentFingerprint(), true);
        $accepted = app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intent);
        $this->assertNotNull($accepted);
        $order = $accepted->order;
        $reviewer = app(OrganizationProvisioning::class)->addMember($org, User::factory()->create(), 'Synthetic independent reviewer', 'executive_director', $actor);
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        config(['finance-estimates.reviewed_order_invoice_issuance' => true]);
        app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, now()->addDays(10)->toDateString());
        $this->approvedFinanceFixture($org, $actor, $order, $reviewer, $activation);
        $this->fakeContext();
        $reservation = app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId);
        $this->configuredClaim();
        config(['workspace.commerce_generation_dispatch' => true, 'commerce-generation-results.enabled' => true, 'queue.default' => 'database']);
        $url = '/portal/commerce/generations';
        $this->withoutVite()->actingAs($buyer)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->has('generations', 0));
        $this->capture($org, $buyer, $order, $reservation);
        $grant = app(DigitalEntitlementIssuance::class)->issue($org, $order->orderId);
        $this->assertNotNull($grant);
        Queue::fake();
        $this->actingAs($buyer)->get($url.'?grant='.$grant->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.submitUrl', $url.'/'.$grant->id)->where('selected.formKind', $kind));
        $handle = session()->get('commerce.generation.review')['handle'];
        $fields = $letterhead
            ? ['organization' => 'Integrated Synthetic', 'tagline' => 'Purposeful work', 'address' => 'Synthetic office', 'email' => 'integrated@example.test']
            : ['name' => 'Integrated Synthetic', 'email' => 'integrated@example.test'];
        $this->postJson($url.'/'.$grant->id, ['review' => $handle, 'fields' => $fields])->assertOk();
        Queue::assertPushed(GenerateReservedOutputJob::class, 1);
        $this->get($url.'?grant='.$grant->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.phase', 'reserved')->where('selected.resultUrl', null));
        $generation = (int) DB::table('commerce_generation_reservations')->value('id');
        auth()->guard('web')->logout();
        (new GenerateReservedOutputJob($org->id, $generation))->handle(app(GenerateReservedOutput::class));
        $this->assertDatabaseCount('commerce_generation_outputs', 1);
        $this->actingAs($buyer)->get($url.'?grant='.$grant->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.phase', 'completed')->where('selected.resultKind', $kind)->where('selected.resultUrl', $url.'/'.$grant->id.'/result'));
        $response = $this->post($url.'/'.$grant->id.'/result')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="'.$kind.'.html"');
        expect($response->getContent())->toContain('Integrated Synthetic');
        if ($letterhead) {
            expect($response->getContent())->toContain('@page{size:A4', 'Purposeful work', 'Synthetic office')->not->toContain('<script');
        }
        expect(hash('sha256', $response->getContent()))->toBe(DB::table('commerce_generation_outputs')->value('sha256'));
        Http::assertNothingSent();
    }
}
