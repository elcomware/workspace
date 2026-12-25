<?php

use App\Contracts\Access\AuditTrail;
use App\Contracts\Commerce\CheckoutConfirmation;
use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\CheckoutIdentity;
use App\Contracts\Commerce\CheckoutRequest;
use App\Contracts\Commerce\CheckoutSession;
use App\Contracts\Commerce\CheckoutStatus;
use App\Contracts\Commerce\DigitalEntitlementIssuance;
use App\Contracts\Commerce\HostedCheckout;
use App\Contracts\Commerce\HostedCheckoutResolver;
use App\Contracts\Commerce\ProviderCaptureCompletion as CompletionScheduler;
use App\Contracts\Commerce\VerifiedProviderCaptures;
use App\Contracts\Finance\OrderSettlementAuthority;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Finance\Actions\DispatchHostedCheckout;
use Modules\Finance\Actions\PrepareHostedCheckoutRelease;
use Modules\Finance\Actions\ProcessHostedCheckoutCapture;
use Modules\Finance\Jobs\CompleteHostedCheckoutCapture;
use Modules\Finance\Services\CheckoutReadinessState;
use Modules\Finance\Services\ProviderCaptureCompletion;
use Modules\Finance\Services\ProviderCaptureCompletionRecovery;
use Tests\Support\Commerce\HostedCheckoutFileFixture;
use Tests\TestCase;

/** Real internal confirmation and accounting authorities with a synthetic provider adapter only. */
final class ProviderCaptureToEntitlementTest extends TestCase
{
    use DatabaseTruncation, HostedCheckoutFileFixture;

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->truncateDatabaseTables();
        }
        parent::tearDown();
    }

    public function test_verified_digital_provider_observation_posts_once_and_enables_real_portal_entitlement(): void
    {
        [$org, $buyer, $order, $reservation] = $this->fileFixture('capture-to-entitlement');
        $issue = app(DigitalEntitlementIssuance::class);
        expect($issue->issue($org, $order->orderId))->toBeNull();
        expect(app(PrepareHostedCheckoutRelease::class)->handle($org, $buyer, $order->orderId))->toBe(CheckoutReadinessState::Ready);
        $context = new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'sandbox');
        $identity = new CheckoutIdentity($context->provider, $context->merchant, $context->mode, 'synthetic-posting-token');
        $creator = $this->mock(HostedCheckout::class, function ($mock) use ($context, $identity): void {
            $mock->shouldReceive('contextForCurrency')->with('XOF')->andReturn($context);
            $mock->shouldReceive('create')->once()->andReturn(new CheckoutSession($identity, 'https://checkout.example.test/session'));
            $mock->shouldNotReceive('confirm', 'confirmEvidence', 'notificationIdentity');
        });
        $this->useHostedCheckout($creator);
        $this->assertNotNull(app(DispatchHostedCheckout::class)->handle($org, $buyer, $order->orderId));
        $reader = $this->mock(HostedCheckout::class, function ($mock) use ($reservation, $identity): void {
            $mock->shouldReceive('confirmEvidence')->once()->andReturnUsing(function (CheckoutRequest $request, CheckoutIdentity $pinned) use ($reservation, $identity): CheckoutConfirmation {
                expect(DB::transactionLevel())->toBe(0);
                expect($pinned)->toEqual($identity)->and($request->reference)->toBe($reservation->reference)->and($request->amountMinor)->toBe(1350);

                return new CheckoutConfirmation(CheckoutStatus::Completed, $pinned, $request->reference, $request->amountMinor, $request->currency, 'session_full_capture', null, null);
            });
            $mock->shouldNotReceive('create', 'confirm', 'contextForCurrency', 'notificationIdentity');
        });
        $this->mock(HostedCheckoutResolver::class, function ($mock) use ($reader): void {
            $mock->shouldNotReceive('selected');
            $mock->shouldReceive('forProvider')->once()->with('synthetic-provider')->andReturn($reader);
        });
        config(['finance-hosted-checkout.confirmation_enabled' => true]);
        expect(app(ProcessHostedCheckoutCapture::class)->handle($org->id, $reservation->id))->toBe(ProviderCaptureCompletion::Unavailable);
        config(['finance-provider-capture.automatic_finalize' => true]);
        // First worker confirms the actual durable observation, but atomic accounting fails.
        // Safe job retry must preserve observation and never confirm or dispatch again.
        $normalAudit = app(AuditTrail::class);
        $audit = Mockery::mock(AuditTrail::class);
        $audit->shouldReceive('record')->andReturnUsing(function (...$args) use ($normalAudit): void {
            if ($args[2] === 'finance.provider_capture.posted') {
                throw new RuntimeException('Synthetic posting audit unavailable.');
            }
            $normalAudit->record(...$args);
        });
        app()->instance(AuditTrail::class, $audit);
        $job = new CompleteHostedCheckoutCapture($org->id, $reservation->id);
        expect(fn () => $job->handle(app(ProcessHostedCheckoutCapture::class)))->toThrow(RuntimeException::class, 'Verified checkout completion needs retry.');
        app()->instance(AuditTrail::class, $normalAudit);
        $observationId = (int) DB::table('hosted_checkout_capture_observations')->value('id');
        $proof = app(VerifiedProviderCaptures::class)->find($org->id, $observationId);
        $this->assertNotNull($proof);
        expect(app(OrderSettlementAuthority::class)->find($org->id, $order->orderId))->toBeNull()->and($issue->issue($org, $order->orderId))->toBeNull();
        $this->assertDatabaseCount('payments', 0);
        expect(DB::table('provider_capture_completion_states')->value('state'))->toBe('retry_required');
        $recovery = app(ProviderCaptureCompletionRecovery::class);
        expect($recovery->due(20))->toBe([]);
        Queue::fake();
        $scheduler = app(CompletionScheduler::class);
        $scheduler->schedule($org->id, $reservation->id + 9999, $observationId);
        Queue::assertNothingPushed();
        $scheduler->schedule($org->id, $reservation->id, $observationId);
        Queue::assertPushed(CompleteHostedCheckoutCapture::class, fn (CompleteHostedCheckoutCapture $job): bool => $job->organizationId === $org->id && $job->reservationId === $reservation->id);
        // Simulate an observation committed before a queue worker could persist any retry marker.
        DB::table('provider_capture_completion_states')->delete();
        $this->travelTo(now()->addMinutes(3));
        expect($recovery->due(20))->toBe([['organizationId' => $org->id, 'reservationId' => $reservation->id]])->and($recovery->due(51))->toBe([]);
        // Retry posts exactly once, then the independently committed Portal stage fails transiently.
        $failedIssue = Mockery::mock(DigitalEntitlementIssuance::class);
        $failedIssue->shouldReceive('issue')->once()->with(Mockery::on(fn ($current) => $current->id === $org->id), $order->orderId)->andThrow(new RuntimeException('Synthetic entitlement worker unavailable.'));
        app()->instance(DigitalEntitlementIssuance::class, $failedIssue);
        expect(Artisan::call('finance:reconcile-provider-captures', ['--limit' => '20']))->toBe(1);
        app()->instance(DigitalEntitlementIssuance::class, $issue);
        expect($recovery->due(20))->toBe([]);
        $this->travelTo(now()->addMinutes(3));
        expect($recovery->due(20))->toBe([['organizationId' => $org->id, 'reservationId' => $reservation->id]]);
        $payment = DB::table('payments')->sole();
        expect($payment->amount)->toBe('1350.0000')->and($payment->recorded_by)->toBeNull();
        $settlement = app(OrderSettlementAuthority::class)->find($org->id, $order->orderId);
        $this->assertNotNull($settlement);
        expect($settlement->verifiedAmount)->toBe('1350.0000')->and($settlement->orderId)->toBe($order->orderId);
        $this->assertDatabaseCount('commerce_entitlement_grants', 0);
        expect(Artisan::call('finance:reconcile-provider-captures', ['--limit' => '20']))->toBe(0);
        expect($recovery->due(20))->toBe([]);
        $grant = $issue->issue($org, $order->orderId);
        $this->assertNotNull($grant);
        expect(app(ProcessHostedCheckoutCapture::class)->handle($org->id, $reservation->id))->toBe(ProviderCaptureCompletion::Fulfilled);
        expect($issue->issue($org, $order->orderId))->toEqual($grant);
        $this->assertDatabaseCount('commerce_entitlement_grants', 1);
        $this->assertDatabaseCount('provider_capture_postings', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('allocations', 1);
        $this->assertDatabaseCount('journal_entries', 2);
        $buyer->forceFill(['email' => 'changed-capture-to-entitlement@example.test', 'email_verified_at' => now()])->save();
        expect(app(OrderSettlementAuthority::class)->find($org->id, $order->orderId))->toEqual($settlement);
        expect($issue->issue($org, $order->orderId))->toBeNull();
        expect(app(ProcessHostedCheckoutCapture::class)->handle($org->id, $reservation->id))->toBe(ProviderCaptureCompletion::SettledDeliveryHeld);
        $this->assertDatabaseCount('commerce_entitlement_grants', 1);
        expect(DB::table('provider_capture_completion_states')->value('state'))->toBe('settled_delivery_held')->and($recovery->due(20))->toBe([]);
        Http::assertNothingSent();
    }
}
