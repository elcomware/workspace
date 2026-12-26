<?php

use App\Contracts\Commerce\BuyerOrderAccess;
use App\Contracts\Commerce\CheckoutBuyerWitness;
use App\Contracts\Commerce\CheckoutConfigurationIdentity;
use App\Contracts\Commerce\CheckoutConfirmation;
use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\CheckoutIdentity;
use App\Contracts\Commerce\CheckoutMinorUnits;
use App\Contracts\Commerce\CheckoutRequest;
use App\Contracts\Commerce\CheckoutSession;
use App\Contracts\Commerce\CheckoutStatus;
use App\Contracts\Commerce\HostedCheckout;
use App\Contracts\Commerce\HostedCheckoutBrowserDestination;
use App\Contracts\Commerce\HostedCheckoutResolver;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Finance\OrderSettlementAuthority;
use App\Contracts\Learning\VerifiedTrainingCheckoutConsent;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Contracts\Sales\TrainingOrderAcceptance;
use App\Contracts\Sales\TrainingOrderReservation;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Modules\Finance\Actions\AddSubAccount;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\ClaimHostedCheckout;
use Modules\Finance\Actions\CreateReviewedOrderInvoice;
use Modules\Finance\Actions\DispatchHostedCheckout;
use Modules\Finance\Actions\ProcessHostedCheckoutCapture;
use Modules\Finance\Models\AutomaticCheckoutExecution;
use Modules\Finance\Models\HostedCheckoutDispatchPreflight;
use Modules\Finance\Models\HostedCheckoutReservation;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\AutomaticBuyerCheckoutPreparation;
use Modules\Finance\Services\AutomaticCheckoutExecutionEvidence;
use Modules\Finance\Services\AutomaticCheckoutPolicies;
use Modules\Finance\Services\CheckoutDispatchAuthority;
use Modules\Finance\Services\CheckoutPurposePreflight;
use Modules\Finance\Services\OrderReceivablePolicies;
use Modules\Finance\Services\ProviderCaptureCompletion;
use Modules\Finance\Services\ProviderClearingPolicyVersions;
use Modules\Learning\Actions\ConfigurePaidLearningOffering;
use Modules\Learning\Actions\CreateCurriculumNode;
use Modules\Learning\Actions\CreateLearningOffering;
use Modules\Learning\Actions\OpenLearningOffering;
use Modules\Learning\Actions\PublishCurriculumRelease;
use Modules\Learning\Actions\ReviewCurriculumTranslation;
use Modules\Learning\Actions\SaveCurriculumTranslation;
use Modules\Learning\Models\LearningGrant;
use Modules\Learning\Models\LearningOffering;
use Modules\Learning\Notifications\LearningRegistrationUpdate;
use Modules\Learning\Services\LearnerAccess;
use Modules\Learning\Services\PaidLearningSeats;
use Modules\Learning\Services\TrainingCheckoutConsents;
use Modules\Portal\Services\CommerceBuyerOrders;
use Modules\Portal\Services\CommerceIntents;
use Tests\Support\Commerce\DigitalOrderFixture;
use Tests\Support\Commerce\HostedCheckoutClaimFixture;
use Tests\TestCase;

final class IntegratedTrainingCheckoutPreparationTest extends TestCase
{
    use DatabaseTruncation, HostedCheckoutClaimFixture;

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->truncateDatabaseTables();
        }
        parent::tearDown();
    }

    public function test_native_training_preparation_uses_reviewed_scope_and_active_hold_without_provider_io(): void
    {
        [$org, $buyer, $participant, $seat, $context, $reserved, $execution] = $this->trainingPreparation();
        $order = $seat->order;
        $preparation = app(AutomaticBuyerCheckoutPreparation::class);
        expect($preparation->prepare($org, $buyer, $order->orderId)?->id)->toBe($reserved->id);
        expect(json_encode($execution))->not->toContain($execution->training_seat_digest)->not->toContain($execution->snapshot_digest);
        $before = now();
        $this->travel(61)->minutes();
        expect($preparation->prepare($org, $buyer, $order->orderId))->toBeNull()
            ->and(app(AutomaticCheckoutExecutionEvidence::class)->find($order, $execution->id)?->id)->toBe($execution->id)
            ->and(app(OrderBilling::class)->find($org->id, $order->orderId)?->remaining)->toBe($order->total);
        expect(DB::table('order_invoice_bindings')->count())->toBe(1)
            ->and(DB::table('hosted_checkout_reservations')->count())->toBe(1)
            ->and(DB::table('hosted_checkout_dispatch_claims')->count())->toBe(0)
            ->and(DB::table('learning_grants')->count())->toBe(0);
        $claims = app(ClaimHostedCheckout::class);
        expect($claims->handle($org, $buyer, $order->orderId))->toBeNull();
        $this->travelTo($before);
        $witness = DB::transaction(fn () => app(BuyerOrderAccess::class)->lockForCheckout($buyer, $org->id, $order->orderId));
        if ($witness === null) {
            throw new RuntimeException('Missing buyer proof.');
        }
        $wrong = new CheckoutBuyerWitness($org->id, $order->orderId, $order->lineId, $order->accountId, $buyer->id, 'training', 'training_intent', (string) Str::uuid());
        expect(DB::transaction(fn () => app(CheckoutPurposePreflight::class)->resolve($order, $wrong, $reserved)))->toBeNull();
        expect($claims->handle($org, $participant, $order->orderId))->toBeNull();
        $permit = $claims->handle($org, $buyer, $order->orderId);
        expect($permit)->not->toBeNull();
        if ($permit === null) {
            throw new RuntimeException('No native training dispatch permit.');
        }
        $proof = HostedCheckoutDispatchPreflight::query()->where('organization_id', $org->id)->whereKey($permit->preflightId)->sole();
        expect($proof->training_seat_digest)->toBe($execution->training_seat_digest)
            ->and($proof->digital_snapshot_digest)->toBeNull()
            ->and($proof->digital_window_digest)->toBeNull()
            ->and($proof->release_readiness_id)->toBeNull();
        $authority = app(CheckoutDispatchAuthority::class);
        expect($authority->provider($org, $buyer, $permit))->not->toBeNull()
            ->and($claims->handle($org, $buyer, $order->orderId))->toBeNull();
        $this->travel(61)->minutes();
        expect($authority->provider($org, $buyer, $permit))->toBeNull()
            ->and(DB::table('hosted_checkout_dispatch_claims')->count())->toBe(1)
            ->and(DB::table('hosted_checkout_sessions')->count())->toBe(0)
            ->and(DB::table('learning_grants')->count())->toBe(0);
    }

    public function test_verified_training_capture_preserves_paid_capacity_until_named_learner_claims(): void
    {
        $this->trainingCapture(false);
    }

    public function test_late_training_capture_is_accounted_for_without_allocating_a_seat(): void
    {
        $this->trainingCapture(true);
    }

    public function test_verified_self_purchase_grants_the_exact_learner_immediately(): void
    {
        $this->trainingCapture(false, true);
    }

    public function test_named_participant_claim_after_ten_days_keeps_the_original_paid_access_window(): void
    {
        $this->trainingCapture(false, false, 10);
    }

    public function test_named_participant_claim_after_the_access_window_requires_allocation_review(): void
    {
        $this->trainingCapture(false, false, 31);
    }

    private function trainingCapture(bool $late, bool $self = false, ?int $claimDelayDays = null): void
    {
        Notification::fake();
        config(['learning.registration_notifications_enabled' => true]);
        [$org, $buyer, $participant, $seat, $context, $reserved, , $offering] = $this->trainingPreparation($self);
        $order = $seat->order;
        $fake = Mockery::mock(HostedCheckout::class);
        $fake->shouldReceive('contextForCurrency')->with('XOF')->andReturn($context);
        $fake->shouldReceive('create')->once()->andReturnUsing(function (CheckoutRequest $request, CheckoutContext $pinned) use ($context, $reserved): CheckoutSession {
            expect(DB::transactionLevel())->toBe(0)
                ->and($pinned)->toEqual($context)
                ->and($request->amountMinor)->toBe($reserved->amount_minor);

            return new CheckoutSession(new CheckoutIdentity($pinned->provider, $pinned->merchant, $pinned->mode, 'synthetic-training-session'), 'https://checkout.example.test/training');
        });
        $fake->shouldReceive('confirmEvidence')->once()->andReturnUsing(function (CheckoutRequest $request, CheckoutIdentity $identity): CheckoutConfirmation {
            expect(DB::transactionLevel())->toBe(0);

            return new CheckoutConfirmation(CheckoutStatus::Completed, $identity, $request->reference, $request->amountMinor, $request->currency, 'session_full_capture', null, null);
        });
        $fake->shouldNotReceive('confirm', 'notificationIdentity');
        $this->app->instance(HostedCheckoutResolver::class, new class($fake) implements HostedCheckoutResolver
        {
            public function __construct(private HostedCheckout $provider) {}

            public function selected(): HostedCheckout
            {
                return $this->provider;
            }

            public function forProvider(string $provider): HostedCheckout
            {
                return $this->provider;
            }
        });
        config(['finance-hosted-checkout.confirmation_enabled' => true, 'finance-provider-capture.automatic_finalize' => true]);
        expect(app(DispatchHostedCheckout::class)->handle($org, $buyer, $order->orderId))->not->toBeNull();
        if ($late) {
            $this->travel(61)->minutes();
        }
        $capture = app(ProcessHostedCheckoutCapture::class);
        $expected = $late ? ProviderCaptureCompletion::SettledDeliveryHeld : ($self ? ProviderCaptureCompletion::Fulfilled : ProviderCaptureCompletion::Settled);
        expect($capture->handle($org->id, $reserved->id))->toBe($expected)
            ->and(app(OrderSettlementAuthority::class)->find($org->id, $order->orderId)?->verifiedAmount)->toBe($order->total);
        $row = DB::table('learning_paid_seats')->where('organization_id', $org->id)->where('order_id', $order->orderId)->sole();
        if ($self) {
            expect($row->state)->toBe('claimed')
                ->and((int) $row->participant_user_id)->toBe($buyer->id)
                ->and((int) $row->grant_id)->toBeGreaterThan(0);
            $access = app(LearnerAccess::class);
            expect($access->active($buyer, (int) $row->grant_id))->not->toBeNull()
                ->and($access->active(User::factory()->create(), (int) $row->grant_id))->toBeNull();
            expect($capture->handle($org->id, $reserved->id, true))->toBe(ProviderCaptureCompletion::Fulfilled)
                ->and(DB::table('learning_grants')->count())->toBe(1)
                ->and(DB::table('provider_capture_postings')->count())->toBe(1);

            return;
        }
        expect($row->state)->toBe($late ? 'review_required' : 'paid')
            ->and($row->settlement_digest)->not->toBeNull()
            ->and(DB::table('learning_grants')->count())->toBe(0);
        expect($capture->handle($org->id, $reserved->id, true))->toBe($expected);
        $token = $seat->claimToken;
        if ($token === null) {
            throw new RuntimeException('Missing participant claim.');
        }
        $this->travel(61)->minutes();
        if (! $late) {
            // Paid but unclaimed capacity survives the checkout clock. Only the second seat is free.
            for ($i = 0; $i < 2; $i++) {
                $candidate = User::factory()->create();
                $this->actingAs($candidate);
                $consent = app(TrainingCheckoutConsents::class);
                $preview = $consent->begin($candidate, $offering->public_key, $candidate->email);
                if ($preview === null) {
                    throw new RuntimeException('Missing second-seat consent.');
                }
                $consent->confirm($candidate, $preview->intentId, $preview->digest);
                if ($i === 0) {
                    expect(app(TrainingOrderAcceptance::class)->accept($org, $candidate, $preview->intentId)?->state)->toBe('held');
                } else {
                    expect(fn () => app(TrainingOrderAcceptance::class)->accept($org, $candidate, $preview->intentId))->toThrow(ValidationException::class);
                }
            }
        }
        $settlement = app(OrderSettlementAuthority::class)->find($org->id, $order->orderId);
        if ($settlement === null) {
            throw new RuntimeException('Independent settlement missing.');
        }
        $verifiedAt = CarbonImmutable::parse($settlement->verifiedFullAt);
        if ($claimDelayDays !== null) {
            $this->travelTo($verifiedAt->addDays($claimDelayDays));
        }
        $seats = app(PaidLearningSeats::class);
        expect($seats->claim($buyer, $seat->seatReference, $token))->toBeNull();
        $result = $seats->claim($participant, $seat->seatReference, $token);
        $missed = $late || ($claimDelayDays !== null && $claimDelayDays >= 30);
        expect($result['state'] ?? null)->toBe($missed ? 'review_required' : 'claimed')
            ->and(DB::table('learning_grants')->count())->toBe($missed ? 0 : 1)
            ->and(DB::table('provider_capture_postings')->count())->toBe(1);
        if (! $missed) {
            expect($seats->claim($participant, $seat->seatReference, $token)['grantId'])->toBe($result['grantId']);
            $grant = LearningGrant::query()->whereKey($result['grantId'])->sole();
            expect($grant->starts_at->equalTo($verifiedAt))->toBeTrue()
                ->and($grant->ends_at?->equalTo($verifiedAt->addDays(30)))->toBeTrue()
                ->and(app(LearnerAccess::class)->active($participant, $grant->id))->not->toBeNull();
            if ($claimDelayDays !== null) {
                $this->travelTo($verifiedAt->addDays(30));
                expect(app(LearnerAccess::class)->active($participant, $grant->id))->toBeNull();
            }
        } elseif ($claimDelayDays !== null) {
            expect(DB::table('learning_paid_seats')->where('reference', $seat->seatReference)->value('state'))->toBe('review_required')
                ->and(app(OrderSettlementAuthority::class)->find($org->id, $order->orderId)?->verifiedAmount)->toBe($order->total);
        }
        Notification::assertSentToTimes($participant, LearningRegistrationUpdate::class, $missed ? 0 : 1);
        if ($participant->id !== $buyer->id) {
            Notification::assertNotSentTo($buyer, LearningRegistrationUpdate::class);
        }
    }

    /** @return array{Organization,User,User,TrainingOrderReservation,CheckoutContext,HostedCheckoutReservation,AutomaticCheckoutExecution,LearningOffering} */
    private function trainingPreparation(bool $self = false): array
    {
        [$org, $buyer, $participant, $seat, $context, $offering, $quote] = $this->trainingSetup($self);
        $order = $seat->order;
        $preparation = app(AutomaticBuyerCheckoutPreparation::class);
        expect($preparation->eligible($org, $self ? User::factory()->create() : $participant, $order->orderId))->toBeFalse()
            ->and($preparation->eligible($org, $buyer, $order->orderId))->toBeTrue();
        $reserved = $preparation->prepare($org, $buyer, $order->orderId);
        expect($reserved)->not->toBeNull();
        if ($reserved === null) {
            throw new RuntimeException('No prepared training checkout.');
        }
        $execution = AutomaticCheckoutExecution::query()->where('organization_id', $org->id)->where('order_id', $order->orderId)->sole();
        expect($execution->purpose)->toBe('training')
            ->and($execution->snapshot_digest)->toBe($quote->digest)
            ->and($execution->training_seat_digest)->toMatch('/^[a-f0-9]{64}$/')
            ->and($reserved->automatic_execution_id)->toBe($execution->id)
            ->and(app(OrderBilling::class)->find($org->id, $order->orderId)?->remaining)->toBe($order->total);

        return [$org, $buyer, $participant, $seat, $context, $reserved, $execution, $offering];
    }

    public function test_training_buyer_uses_actual_payment_routes_and_durable_workers(): void
    {
        $this->trainingBuyerHttp(false);
    }

    public function test_released_training_payment_can_still_be_reconciled_after_seat_expiry(): void
    {
        $this->trainingBuyerHttp(true);
    }

    private function trainingBuyerHttp(bool $late): void
    {
        [$org, $buyer, $participant, $seat, $context] = $this->trainingSetup(true);
        $order = $seat->order;
        $amount = CheckoutMinorUnits::fromAcceptedDecimal($order->total, $order->minorUnits);
        $fake = Mockery::mock(HostedCheckout::class, HostedCheckoutBrowserDestination::class);
        $fake->shouldReceive('contextForCurrency')->with('XOF')->andReturn($context);
        $fake->shouldReceive('supportsBrowserDestination')->with($context)->andReturn(true);
        $fake->shouldReceive('browserDestination')->andReturn('https://checkout.example.test/training');
        $fake->shouldReceive('create')->once()->andReturnUsing(function (CheckoutRequest $request, CheckoutContext $pinned) use ($context, $amount): CheckoutSession {
            expect(DB::transactionLevel())->toBe(0)->and($pinned)->toEqual($context)->and($request->amountMinor)->toBe($amount);

            return new CheckoutSession(new CheckoutIdentity($pinned->provider, $pinned->merchant, $pinned->mode, 'synthetic-training-session-http'), 'https://checkout.example.test/training');
        });
        $fake->shouldReceive('confirmEvidence')->once()->andReturnUsing(function (CheckoutRequest $request, CheckoutIdentity $identity): CheckoutConfirmation {
            expect(DB::transactionLevel())->toBe(0);

            return new CheckoutConfirmation(CheckoutStatus::Completed, $identity, $request->reference, $request->amountMinor, $request->currency, 'session_full_capture', null, null);
        });
        $fake->shouldNotReceive('confirm', 'notificationIdentity');
        $this->app->instance(HostedCheckoutResolver::class, new class($fake) implements HostedCheckoutResolver
        {
            public function __construct(private HostedCheckout $provider) {}

            public function selected(): HostedCheckout
            {
                return $this->provider;
            }

            public function forProvider(string $provider): HostedCheckout
            {
                return $this->provider;
            }
        });
        config(['app.public_site_organization' => $org->slug, 'workspace.commerce_order_review' => true,
            'finance-hosted-checkout.buyer_enabled' => true, 'finance-hosted-checkout.buyer_release_seconds' => 120,
            'finance-hosted-checkout.confirmation_enabled' => true, 'finance-provider-capture.automatic_finalize' => true, 'queue.default' => 'database']);
        $path = '/portal/commerce/orders/'.$order->reference.'/payment';
        $this->withoutVite()->actingAs(User::factory()->create())->get($path)->assertNotFound();
        $this->actingAs($buyer)->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('payment.startUrl', $path.'/start')->where('payment.redirectUrl', null));
        $this->get($path.'/receipt')->assertNotFound();
        $this->get('/portal/documents?kind=purchase')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('documents.rows', 1)->where('documents.rows.0.reference', $order->reference)->where('documents.receiptUrl', null));
        $this->post($path.'/start')->assertRedirect($path);
        $this->post($path.'/start')->assertRedirect($path);
        $this->assertDatabaseCount('automatic_buyer_checkout_requests', 1);
        $this->assertDatabaseCount('automatic_checkout_executions', 0);
        $this->assertDatabaseCount('jobs', 1);
        auth()->guard('web')->logout();
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'commerce_checkout_database', '--queue' => 'commerce-checkout', '--once' => true]));
        $this->assertDatabaseCount('automatic_checkout_executions', 1);
        $this->assertDatabaseCount('hosted_checkout_buyer_requests', 1);
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'commerce_checkout_database', '--queue' => 'commerce-checkout', '--once' => true]));
        $this->actingAs($buyer)->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('payment.state', 'ready')->where('payment.redirectUrl', $path.'/continue'));
        $this->post($path.'/continue')->assertRedirect('https://checkout.example.test/training');
        $this->post($path.'/continue')->assertNotFound();
        if ($late) {
            $this->travel(61)->minutes();
        }
        $this->get('/portal/commerce/return?status=paid')->assertRedirect($path);
        $this->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('payment.state', 'confirmation_pending'));
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('learning_grants', 0);
        $this->post($path.'/refresh')->assertRedirect($path);
        auth()->guard('web')->logout();
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'commerce_checkout_database', '--queue' => 'commerce-checkout', '--once' => true]));
        $this->assertDatabaseCount('hosted_checkout_capture_observations', 1);
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'default', '--once' => true]));
        $this->actingAs($buyer)->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('payment.state', 'verified_paid')->where('payment.refreshUrl', null)
            ->where('training.state', $late ? 'review_required' : 'claimed')->where('receiptUrl', $path.'/receipt'));
        $this->get('/portal/documents?kind=purchase')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('documents.selected.reference', $order->reference)->where('documents.receiptUrl', $path.'/receipt')->missing('documents.selected.buyerFingerprint'));
        $receipt = DB::table('payments')->where('organization_id', $org->id)->value('reference');
        $this->get($path.'/receipt')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertInertia(fn (AssertableInertia $page) => $page->where('receipt.reference', $receipt)
            ->where('receipt.amount', $order->total)->where('receipt.orderReference', $order->reference)->missing('receipt.externalReference'));
        $this->actingAs(User::factory()->create())->get($path.'/receipt')->assertNotFound();
        $this->get('/portal/documents?kind=purchase')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('documents.rows', 0)->where('documents.receiptUrl', null));
        $this->actingAs($buyer);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('learning_grants', $late ? 0 : 1);
        if ($late) {
            expect(DB::table('learning_paid_seats')->where('order_id', $order->orderId)->value('state'))->toBe('review_required');
        } else {
            $grant = (int) DB::table('learning_grants')->where('user_id', $buyer->id)->value('id');
            expect(app(LearnerAccess::class)->active($buyer, $grant))->not->toBeNull();
        }
        $this->post($path.'/start')->assertNotFound();
        $this->post($path.'/refresh')->assertNotFound();
    }

    public function test_native_offering_quote_and_explicit_consent_create_one_real_order(): void
    {
        [$org, , , , $context, $offering, , $actor] = $this->trainingSetup(false);
        $fake = Mockery::mock(HostedCheckout::class, HostedCheckoutBrowserDestination::class);
        $fake->shouldReceive('contextForCurrency')->with('XOF')->andReturn($context);
        $fake->shouldReceive('supportsBrowserDestination')->with($context)->andReturn(true);
        $fake->shouldNotReceive('create', 'confirm', 'confirmEvidence', 'notificationIdentity');
        $this->useHostedCheckout($fake);
        config(['app.public_site_organization' => $org->slug, 'workspace.commerce_order_review' => true,
            'finance-hosted-checkout.buyer_enabled' => true, 'finance-hosted-checkout.buyer_release_seconds' => 120,
            'finance-hosted-checkout.confirmation_enabled' => true, 'finance-provider-capture.automatic_finalize' => true, 'workspace.training_checkout_enabled' => false]);
        $buyer = User::factory()->create();
        $participant = User::factory()->create();
        $path = '/portal/learning/register/'.$offering->public_key;
        $this->withoutVite()->actingAs($buyer)->postJson($path.'/quote', ['participantEmail' => $participant->email])->assertNotFound();
        config(['workspace.training_checkout_enabled' => true]);
        $this->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('offering.instantCheckout', true));
        $quote = $this->postJson($path.'/quote', ['participantEmail' => $participant->email])->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('self', false)->assertJsonMissingPath('buyerFingerprint')->assertJsonMissingPath('participantFingerprint')->json();
        $this->assertDatabaseCount('sales_orders', 2);
        $this->postJson($path.'/purchase', ['review' => $quote['review'], 'accepted' => false])->assertUnprocessable();
        $this->assertDatabaseCount('sales_orders', 2);
        $this->actingAs($participant)->postJson($path.'/purchase', ['review' => $quote['review'], 'accepted' => true])->assertUnprocessable();
        $response = $this->actingAs($buyer)->postJson($path.'/purchase', ['review' => $quote['review'], 'accepted' => true, 'total' => '1.0000'])->assertCreated()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('state', 'held')->json();
        expect($response['claimCode'])->toMatch('/^[a-f0-9]{64}$/')->and($response['next'])->toStartWith('/portal/commerce/orders/')->not->toContain($response['claimCode']);
        $this->assertDatabaseCount('sales_orders', 3);
        $this->assertDatabaseCount('learning_paid_seats', 2);
        $this->assertDatabaseCount('learning_grants', 0);
        $this->assertDatabaseCount('invoices', 0);
        $this->postJson($path.'/purchase', ['review' => $quote['review'], 'accepted' => true])->assertCreated()->assertJsonPath('next', $response['next']);
        $this->assertDatabaseCount('sales_orders', 3);
        $this->get($response['next'])->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('order.total', $quote['total'])->where('payment.state', 'awaiting_payment'));
        $this->get('/portal/commerce/orders')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('orders', 1)->where('orders.0.total', $quote['total'])->where('orders.0.fulfilment', 'service'));
        $this->actingAs($participant)->get('/portal/commerce/orders')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('orders', 0));
        Storage::fake('local');
        Storage::fake('public');
        [, $prepared] = DigitalOrderFixture::inOrganization($org, $actor);
        $this->actingAs($buyer);
        $intent = (string) Str::uuid();
        app(CommerceIntents::class)->accept($org, $buyer, $intent, $prepared->purchase->offerCode, 'XOF', $prepared->intentFingerprint(), true);
        $digital = app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intent);
        if ($digital === null) {
            throw new RuntimeException('No accepted digital comparison order.');
        }
        $this->get('/portal/commerce/orders')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('orders', 2)
            ->where('orders.0.reference', $digital->order->reference)->where('orders.0.fulfilment', 'template')->where('orders.1.fulfilment', 'service'));
        $this->get('/portal/commerce/orders/'.$digital->order->reference.'/payment')->assertOk();
        $this->get($response['next'])->assertOk();
        $directory = app(CommerceBuyerOrders::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $small = $directory->page($org, $buyer, 1);
        $smallQueries = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($small['orders'])->toHaveCount(2);
        for ($i = 0; $i < 24; $i++) {
            $intent = (string) Str::uuid();
            app(CommerceIntents::class)->accept($org, $buyer, $intent, $prepared->purchase->offerCode, 'XOF', $prepared->intentFingerprint(), true);
            expect(app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intent))->not->toBeNull();
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $large = $directory->page($org, $buyer, 1);
        $largeQueries = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($large['orders'])->toHaveCount(25)
            ->and($large['hasMore'])->toBeTrue()
            ->and($largeQueries)->toBeLessThanOrEqual($smallQueries + 2);
        $secondPage = $directory->page($org, $buyer, 2);
        expect($secondPage['orders'])->toHaveCount(1)
            ->and($secondPage['orders'][0]->fulfilment)->toBe('service')
            ->and($secondPage['hasMore'])->toBeFalse();
    }

    /** @return array{Organization,User,User,TrainingOrderReservation,CheckoutContext,LearningOffering,VerifiedTrainingCheckoutConsent,Membership} */
    private function trainingSetup(bool $self): array
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Actual automatic Finance transactions require PostgreSQL.');
        }
        Http::fake();
        Http::preventStrayRequests();
        [$org, $actor, $exemplar, $reviewer] = $this->acceptedOrderFixture('training-auto-preparation', 'training');
        $parent = null;
        $root = null;
        foreach (['course', 'module', 'unit', 'lesson'] as $kind) {
            $node = app(CreateCurriculumNode::class)->handle($org, $actor, $parent, $kind, 'en');
            $root ??= $node->id;
            $translation = app(SaveCurriculumTranslation::class)->handle($org, $actor, $node->id, 'en', 0, $kind, 'Notes');
            app(ReviewCurriculumTranslation::class)->handle($org, $actor, $node->id, 'en', $translation->revision);
            $parent = $node->id;
        }
        if ($root === null) {
            throw new RuntimeException('No course.');
        }
        $release = app(PublishCurriculumRelease::class)->handle($org, $actor, $root, ['en'], 0);
        $offering = app(CreateLearningOffering::class)->handle($org, $actor, $release->id, $release->root_node_id, 'en', 'self_paced', 2, null, null);
        app(ConfigurePaidLearningOffering::class)->handle($org, $actor, $offering->id, str_replace('_', '-', $exemplar->offerCode), $exemplar->currency, 60, 30);
        app(OpenLearningOffering::class)->handle($org, $actor, $offering->id);
        $buyer = User::factory()->create();
        $participant = $self ? $buyer : User::factory()->create();
        $this->actingAs($buyer);
        $consents = app(TrainingCheckoutConsents::class);
        $quote = $consents->begin($buyer, $offering->public_key, $participant->email);
        if ($quote === null) {
            throw new RuntimeException('No quote.');
        }
        $consents->confirm($buyer, $quote->intentId, $quote->digest);
        $seat = app(TrainingOrderAcceptance::class)->accept($org, $buyer, $quote->intentId);
        if ($seat === null) {
            throw new RuntimeException('No seat.');
        }
        $order = $seat->order;
        $context = new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'sandbox');
        $this->fakeContext($context);
        $this->configuredClaim();
        config(['finance-estimates.reviewed_order_invoice_issuance' => true, 'finance-receivable.enabled' => true,
            'finance-provider-capture.enabled' => true, 'finance-hosted-checkout.automatic_preparation_enabled' => true]);
        $preparation = app(AutomaticBuyerCheckoutPreparation::class);
        expect($preparation->eligible($org, $buyer, $order->orderId))->toBeFalse();
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        app(ApplyChartOfAccounts::class)->handle($org, $order->sellerId);
        $accounts = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->whereIn('role', ['receivable', 'sales', 'vat_collected'])->pluck('id', 'role');
        $income = app(OrderReceivablePolicies::class);
        $mapping = $income->submitForOrder($org, $actor, $order->orderId, $activation, $accounts['receivable'], $accounts['sales'], $accounts['vat_collected'], $reviewer->id, null);
        $income->decide($org, $reviewer, $order->sellerId, $mapping->id, $mapping->binding, 'approved');
        $receivable = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->where('role', 'receivable')->sole();
        $clearing = app(AddSubAccount::class)->handle($org, $actor, $order->sellerId, $receivable->id, $receivable->code.'99', 'Synthetic clearing');
        $versions = app(ProviderClearingPolicyVersions::class);
        $version = $versions->submit($org, $actor, $order->sellerId, $context, $clearing->id, $receivable->id, today()->toDateString(), null, $reviewer->id, null);
        $versions->decide($org, $reviewer, $order->sellerId, $version->id, $version->binding, 'approved');
        $this->mock(CheckoutConfigurationIdentity::class, fn ($mock) => $mock->shouldReceive('forCurrency')->with('XOF')->andReturn($context));
        $policies = app(AutomaticCheckoutPolicies::class);
        $policy = $policies->submit($org, $actor, $order->orderId, $mapping->id, $version->id, today()->toDateString(), today()->addDays(5)->toDateString(), 0, 'en', $reviewer->id, null);
        $policies->decide($org, $reviewer, $policy->id, $policy->binding, 'approved');
        expect(fn () => app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, today()->toDateString()))
            ->toThrow(ValidationException::class);
        expect(DB::table('invoices')->count())->toBe(0);

        return [$org, $buyer, $participant, $seat, $context, $offering, $quote, $actor];
    }
}
