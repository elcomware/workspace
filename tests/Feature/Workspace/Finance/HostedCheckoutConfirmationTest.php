<?php

use App\Contracts\Commerce\CheckoutConfirmation;
use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\CheckoutIdentity;
use App\Contracts\Commerce\CheckoutRequest;
use App\Contracts\Commerce\CheckoutSession;
use App\Contracts\Commerce\CheckoutStatus;
use App\Contracts\Commerce\HostedCheckout;
use App\Contracts\Commerce\HostedCheckoutResolver;
use App\Contracts\Commerce\ProviderCaptureCompletion;
use App\Contracts\Commerce\VerifiedProviderCaptures;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Finance\Actions\ConfirmHostedCheckout;
use Modules\Finance\Actions\DispatchHostedCheckout;
use Modules\Finance\Actions\PrepareHostedCheckoutRelease;
use Modules\Finance\Actions\ProcessHostedCheckoutCapture;
use Modules\Finance\Actions\QueueProviderCheckoutConfirmation;
use Modules\Finance\Actions\RecheckHostedCheckout;
use Modules\Finance\Jobs\CompleteHostedCheckoutCapture;
use Modules\Finance\Jobs\ConfirmHostedCheckoutJob;
use Modules\Finance\Models\HostedCheckoutCaptureObservation;
use Modules\Finance\Services\CheckoutReadinessState;
use Tests\Support\Commerce\HostedCheckoutFileFixture;
use Tests\TestCase;

/** Exact synthetic digital purchase and provider read; never actual HTTP or financial settlement. */
final class HostedCheckoutConfirmationTest extends TestCase
{
    use DatabaseTruncation, HostedCheckoutFileFixture;

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->truncateDatabaseTables();
        }
        parent::tearDown();
    }

    public function test_completed_verified_provider_read_records_one_durable_capture_after_buyer_access_revocation(): void
    {
        [$org, $buyer, $order, $reservation] = $this->fileFixture('confirm-digital-file');
        expect(app(PrepareHostedCheckoutRelease::class)->handle($org, $buyer, $order->orderId))->toBe(CheckoutReadinessState::Ready);
        $context = new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'sandbox');
        $identity = new CheckoutIdentity($context->provider, $context->merchant, $context->mode, 'synthetic-confirm-opaque-token');
        $creator = $this->mock(HostedCheckout::class, function ($mock) use ($context, $identity): void {
            $mock->shouldReceive('contextForCurrency')->with('XOF')->andReturn($context);
            $mock->shouldReceive('create')->once()->andReturn(new CheckoutSession($identity, 'https://checkout.example.test/session'));
            $mock->shouldNotReceive('confirm', 'confirmEvidence', 'notificationIdentity');
        });
        $this->useHostedCheckout($creator);
        $this->assertNotNull(app(DispatchHostedCheckout::class)->handle($org, $buyer, $order->orderId));
        $buyer->forceFill(['email' => 'changed-confirm-buyer@example.test', 'email_verified_at' => now()])->save();
        $reader = $this->mock(HostedCheckout::class, function ($mock) use ($reservation, $identity): void {
            $mock->shouldReceive('confirmEvidence')->once()->andReturnUsing(function (CheckoutRequest $request, CheckoutIdentity $pinned) use ($reservation, $identity): CheckoutConfirmation {
                expect(DB::transactionLevel())->toBe(0);
                expect($pinned)->toEqual($identity)->and($request->reference)->toBe($reservation->reference)->and($request->amountMinor)->toBe(1350);

                return new CheckoutConfirmation(CheckoutStatus::Completed, $pinned, $request->reference, $request->amountMinor, $request->currency, 'session_full_capture', null, null);
            });
            $mock->shouldNotReceive('create', 'confirm', 'contextForCurrency', 'notificationIdentity');
        });
        $resolver = $this->mock(HostedCheckoutResolver::class, function ($mock) use ($reader): void {
            $mock->shouldNotReceive('selected');
            $mock->shouldReceive('forProvider')->once()->with('synthetic-provider')->andReturn($reader);
        });
        $confirm = app(ConfirmHostedCheckout::class);
        expect($confirm->handle($org->id, $reservation->id))->toBeNull(); // Independent gate defaults off.
        config(['finance-hosted-checkout.confirmation_enabled' => true, 'finance-provider-capture.automatic_finalize' => true]);
        $this->mock(ProviderCaptureCompletion::class, function ($mock) use ($org, $reservation): void {
            $mock->shouldReceive('schedule')->once()->andReturnUsing(function (int $organizationId, int $reservationId, int $observationId) use ($org, $reservation): void {
                expect(DB::transactionLevel())->toBe(0)->and($organizationId)->toBe($org->id)->and($reservationId)->toBe($reservation->id);
                expect(DB::table('hosted_checkout_capture_observations')->where('id', $observationId)->exists())->toBeTrue();
                // Simulated queue unavailability must not roll back the already committed funds observation.
                throw new RuntimeException('Synthetic scheduling failure.');
            });
        });
        $confirm = app(ConfirmHostedCheckout::class);
        expect(DB::transaction(fn () => $confirm->handle($org->id, $reservation->id)))->toBeNull();
        expect($confirm->handle($org->id, $reservation->id))->toBe(CheckoutStatus::Completed);
        expect($confirm->handle($org->id, $reservation->id))->toBe(CheckoutStatus::Completed); // Durable observation: no second confirm.
        $observation = DB::table('hosted_checkout_capture_observations')->sole();
        $proof = app(VerifiedProviderCaptures::class)->find($org->id, $observation->id);
        $this->assertNotNull($proof);
        expect($proof->amountMinor)->toBe(1350)->and($proof->currency)->toBe('XOF')->and($proof->minorUnits)->toBe(0)
            ->and($proof->orderId)->toBe($order->orderId)->and($proof->providerCapturedAt)->toBeNull()->and($proof->timingBasis)->toBe('verified_observed')
            ->and($proof->context)->toEqual($context)->and($proof->captureIdentityDigest)->not->toBe($identity->externalReference);
        expect(DB::transaction(fn () => app(VerifiedProviderCaptures::class)->lock($org->id, $observation->id)))->toEqual($proof);
        expect(app(VerifiedProviderCaptures::class)->find($org->id + 99999, $observation->id))->toBeNull();
        expect(json_encode($proof))->toBe('[]');
        expect(fn () => serialize($proof))->toThrow(LogicException::class);
        $model = HostedCheckoutCaptureObservation::query()->sole();
        expect(fn () => $model->forceFill(['amount_minor' => 1])->save())->toThrow(LogicException::class);
        expect(fn () => $model->delete())->toThrow(LogicException::class);
        $duplicate = (array) $observation;
        unset($duplicate['id']);
        expect(fn () => DB::transaction(fn () => DB::table('hosted_checkout_capture_observations')->insert($duplicate)))->toThrow(QueryException::class);
        $rollback = require base_path('Modules/Finance/database/migrations/2026_12_26_000241_create_hosted_checkout_capture_observations.php');
        expect(fn () => $rollback->down())->toThrow(RuntimeException::class);
        $buyer->delete();
        expect(app(VerifiedProviderCaptures::class)->find($org->id, $observation->id))->toEqual($proof);
        $this->assertDatabaseCount('hosted_checkout_capture_observations', 1);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('allocations', 0);
        Http::assertNothingSent();
    }

    public function test_pending_or_mismatched_confirmation_never_records_capture_and_exact_provider_time_is_retained(): void
    {
        [$org, $reservation, $identity] = $this->fixedSessionFixture('confirm-mismatch');
        config(['finance-hosted-checkout.confirmation_enabled' => true, 'finance-provider-capture.automatic_finalize' => true]);
        $this->mock(ProviderCaptureCompletion::class, fn ($mock) => $mock->shouldNotReceive('schedule'));
        $reference = $reservation->reference;
        $amount = $reservation->amount_minor;
        $at = now()->utc()->format('Y-m-d\TH:i:sP');
        $badIdentity = new CheckoutIdentity($identity->provider, 'wrong-synthetic-merchant', $identity->mode, $identity->externalReference);
        $responses = [
            new CheckoutConfirmation(CheckoutStatus::Pending, $identity, $reference, $amount, 'XOF', null, null, null),
            new CheckoutConfirmation(CheckoutStatus::Completed, $identity, $reference, $amount - 1, 'XOF', 'session_full_capture', null, null),
            new CheckoutConfirmation(CheckoutStatus::Completed, $badIdentity, $reference, $amount, 'XOF', 'session_full_capture', null, null),
            new CheckoutConfirmation(CheckoutStatus::Completed, $identity, $reference, $amount, 'XOF', 'session_full_capture', null, now()->addDay()->utc()->format('Y-m-d\TH:i:sP')),
            new CheckoutConfirmation(CheckoutStatus::Completed, $identity, $reference, $amount, 'XOF', 'session_full_capture', null, $at),
        ];
        $reader = $this->mock(HostedCheckout::class, function ($mock) use ($responses): void {
            $mock->shouldReceive('confirmEvidence')->times(count($responses))->andReturn(...$responses);
            $mock->shouldNotReceive('create', 'confirm', 'notificationIdentity');
        });
        $this->mock(HostedCheckoutResolver::class, function ($mock) use ($reader, $responses): void {
            $mock->shouldReceive('forProvider')->times(count($responses))->with('synthetic-provider')->andReturn($reader);
            $mock->shouldNotReceive('selected');
        });
        $confirm = app(ConfirmHostedCheckout::class);
        expect($confirm->handle($org->id, $reservation->id))->toBe(CheckoutStatus::Pending);
        for ($i = 0; $i < 3; $i++) {
            expect($confirm->handle($org->id, $reservation->id))->toBeNull();
            $this->assertDatabaseCount('hosted_checkout_capture_observations', 0);
        }
        expect($confirm->handle($org->id, $reservation->id, false))->toBe(CheckoutStatus::Completed); // The finalizer's own explicit confirmation never recursively schedules itself.
        expect($confirm->handle($org->id, $reservation->id))->toBe(CheckoutStatus::Completed); // Replay does not schedule.
        $observation = HostedCheckoutCaptureObservation::query()->sole();
        $proof = app(VerifiedProviderCaptures::class)->find($org->id, $observation->id);
        $this->assertNotNull($proof);
        expect($proof->providerCapturedAt)->toBe($at)->and($proof->timingBasis)->toBe('provider_captured');
        expect($reservation->refresh()->state)->toBe('session_ready');
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
    }

    public function test_independent_confirmation_sessions_coalesce_same_completed_capture_and_preserve_actual_funds(): void
    {
        [$org, $reservation, $identity] = $this->fixedSessionFixture('confirm-race');
        config(['finance-hosted-checkout.confirmation_enabled' => true]);
        $default = DB::getDefaultConnection();
        $otherName = 'checkout_confirm_race_test';
        config(['database.connections.'.$otherName => config('database.connections.'.$default)]);
        $other = DB::connection($otherName);
        expect(DB::selectOne('SELECT pg_backend_pid() AS pid')->pid)->not->toBe($other->selectOne('SELECT pg_backend_pid() AS pid')->pid);
        $calls = 0;
        $reader = $this->mock(HostedCheckout::class, function ($mock) use ($org, $reservation, $identity, $default, $otherName, &$calls): void {
            $mock->shouldReceive('confirmEvidence')->twice()->andReturnUsing(function (CheckoutRequest $request, CheckoutIdentity $pinned) use ($org, $reservation, $identity, $default, $otherName, &$calls): CheckoutConfirmation {
                expect(DB::transactionLevel())->toBe(0);
                expect($pinned)->toEqual($identity);
                if (++$calls === 1) {
                    DB::setDefaultConnection($otherName);
                    try {
                        expect(app(ConfirmHostedCheckout::class)->handle($org->id, $reservation->id))->toBe(CheckoutStatus::Completed);
                        $this->assertDatabaseCount('hosted_checkout_capture_observations', 1);
                    } finally {
                        DB::setDefaultConnection($default);
                    }
                    // Actual already-confirmed funds remain durable even if a dispatch or confirmation gate is later disabled.
                    config(['finance-hosted-checkout.dispatch_enabled' => false, 'finance-hosted-checkout.confirmation_enabled' => false]);
                }

                return new CheckoutConfirmation(CheckoutStatus::Completed, $pinned, $request->reference, $request->amountMinor, $request->currency, 'session_full_capture', null, null);
            });
            $mock->shouldNotReceive('create', 'confirm', 'notificationIdentity');
        });
        $this->mock(HostedCheckoutResolver::class, function ($mock) use ($reader): void {
            $mock->shouldReceive('forProvider')->twice()->with('synthetic-provider')->andReturn($reader);
            $mock->shouldNotReceive('selected');
        });
        try {
            expect(app(ConfirmHostedCheckout::class)->handle($org->id, $reservation->id))->toBe(CheckoutStatus::Completed);
        } finally {
            DB::purge($otherName);
        }
        $this->assertDatabaseCount('hosted_checkout_capture_observations', 1);
        $observation = HostedCheckoutCaptureObservation::query()->sole();
        expect(app(VerifiedProviderCaptures::class)->find($org->id, $observation->id))->not->toBeNull();
        expect(DB::table('audit_events')->where('action', 'finance.checkout.capture_observed')->count())->toBe(1);
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
    }

    public function test_scoped_notification_only_queues_authoritative_confirmation_and_never_trusts_payload(): void
    {
        [$org, $reservation, $identity] = $this->fixedSessionFixture('notification-recheck');
        Queue::fake();
        $payload = ['status' => 'completed', 'amount' => 1];
        $reader = $this->mock(HostedCheckout::class, function ($mock) use ($payload, $identity): void {
            $mock->shouldReceive('notificationIdentity')->with($payload)->once()->andReturn($identity);
            $mock->shouldReceive('notificationIdentity')->with(['unknown' => true])->once()->andReturnNull();
            $mock->shouldNotReceive('create', 'confirm', 'confirmEvidence');
        });
        $this->mock(HostedCheckoutResolver::class, function ($mock) use ($reader): void {
            $mock->shouldReceive('forProvider')->with('synthetic-provider')->twice()->andReturn($reader);
            $mock->shouldNotReceive('selected');
        });
        $trigger = app(QueueProviderCheckoutConfirmation::class);
        expect($trigger->handle('synthetic-provider', $payload))->toBeFalse();
        config(['finance-hosted-checkout.confirmation_enabled' => true]);
        expect($trigger->handle('synthetic-provider', ['unknown' => true]))->toBeFalse();
        expect($trigger->handle('synthetic-provider', $payload))->toBeTrue();
        Queue::assertPushed(ConfirmHostedCheckoutJob::class, fn ($job) => $job->organizationId === $org->id && $job->reservationId === $reservation->id);
        $this->assertDatabaseCount('hosted_checkout_capture_observations', 0);
        Http::assertNothingSent();
    }

    public function test_durable_pending_recheck_is_bounded_and_cooldown_is_shared_by_queue_sources(): void
    {
        [$org, $reservation, $identity] = $this->fixedSessionFixture('durable-recheck');
        Queue::fake();
        config(['finance-hosted-checkout.confirmation_enabled' => true]);
        $reader = $this->mock(HostedCheckout::class, function ($mock) use ($identity, $reservation): void {
            $mock->shouldReceive('confirmEvidence')->twice()->andReturn(
                new CheckoutConfirmation(CheckoutStatus::Pending, $identity, $reservation->reference, $reservation->amount_minor, 'XOF', null, null, null),
                new CheckoutConfirmation(CheckoutStatus::Completed, $identity, $reservation->reference, $reservation->amount_minor, 'XOF', 'session_full_capture', null, null),
            );
            $mock->shouldNotReceive('create', 'confirm', 'notificationIdentity');
        });
        $this->mock(HostedCheckoutResolver::class, function ($mock) use ($reader): void {
            $mock->shouldReceive('forProvider')->with('synthetic-provider')->twice()->andReturn($reader);
            $mock->shouldNotReceive('selected');
        });
        $action = app(RecheckHostedCheckout::class);
        $this->artisan('finance:recheck-hosted-checkouts')->assertSuccessful();
        Queue::assertNothingPushed();
        config(['finance-hosted-checkout.reconciliation_enabled' => true]);
        $this->artisan('finance:recheck-hosted-checkouts', ['--limit' => 1])->assertSuccessful();
        Queue::assertPushed(ConfirmHostedCheckoutJob::class, fn ($job) => $job->automatic && $job->organizationId === $org->id);
        (new ConfirmHostedCheckoutJob($org->id, $reservation->id, true))->handle($action);
        $this->assertDatabaseHas('hosted_checkout_rechecks', ['organization_id' => $org->id, 'reservation_id' => $reservation->id, 'attempts' => 1, 'last_status' => 'pending']);
        (new ConfirmHostedCheckoutJob($org->id, $reservation->id))->handle($action);
        (new ConfirmHostedCheckoutJob($org->id + 99999, $reservation->id))->handle($action);
        $this->travel(2)->minutes();
        (new ConfirmHostedCheckoutJob($org->id, $reservation->id, true))->handle($action);
        $this->assertDatabaseHas('hosted_checkout_rechecks', ['organization_id' => $org->id, 'reservation_id' => $reservation->id, 'attempts' => 2, 'last_status' => 'completed', 'next_check_at' => null]);
        (new ConfirmHostedCheckoutJob($org->id, $reservation->id))->handle($action);
        $this->assertDatabaseCount('hosted_checkout_capture_observations', 1);
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
    }

    public function test_unavailable_vault_has_durable_backoff_and_stops_automatic_checks(): void
    {
        [$org, $reservation] = $this->fixedSessionFixture('unavailable-recheck');
        config(['finance-hosted-checkout.confirmation_enabled' => true, 'finance-hosted-checkout.reconciliation_enabled' => true, 'finance-hosted-checkout.lookup_key' => null]);
        $this->mock(HostedCheckoutResolver::class, fn ($mock) => $mock->shouldNotReceive('selected', 'forProvider'));
        $action = app(RecheckHostedCheckout::class);
        for ($i = 0; $i < 10; $i++) {
            $action->handle($org->id, $reservation->id, true);
            $this->travel(2)->hours();
        }
        $this->assertDatabaseHas('hosted_checkout_rechecks', ['organization_id' => $org->id, 'reservation_id' => $reservation->id, 'attempts' => 8, 'last_status' => 'unavailable', 'next_check_at' => null]);
        Queue::fake();
        $this->artisan('finance:recheck-hosted-checkouts')->assertSuccessful();
        Queue::assertNothingPushed();
        $this->artisan('finance:recheck-hosted-checkouts', ['--limit' => 51])->assertExitCode(2);
        $this->assertDatabaseCount('hosted_checkout_capture_observations', 0);
        Http::assertNothingSent();
    }

    public function test_queued_authoritative_read_schedules_actual_accounting_completion_and_grant_once(): void
    {
        [$org, $buyer, $order, $reservation] = $this->fileFixture('recheck-to-entitlement');
        expect(app(PrepareHostedCheckoutRelease::class)->handle($org, $buyer, $order->orderId))->toBe(CheckoutReadinessState::Ready);
        $context = new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'sandbox');
        $identity = new CheckoutIdentity($context->provider, $context->merchant, $context->mode, 'synthetic-recheck-entitlement-token');
        $creator = $this->mock(HostedCheckout::class, function ($mock) use ($context, $identity): void {
            $mock->shouldReceive('contextForCurrency')->with('XOF')->andReturn($context);
            $mock->shouldReceive('create')->once()->andReturn(new CheckoutSession($identity, 'https://checkout.example.test/session'));
            $mock->shouldNotReceive('confirm', 'confirmEvidence', 'notificationIdentity');
        });
        $this->useHostedCheckout($creator);
        $this->assertNotNull(app(DispatchHostedCheckout::class)->handle($org, $buyer, $order->orderId));
        $reader = $this->mock(HostedCheckout::class, function ($mock) use ($identity, $reservation): void {
            $mock->shouldReceive('confirmEvidence')->once()->andReturn(new CheckoutConfirmation(
                CheckoutStatus::Completed, $identity, $reservation->reference, $reservation->amount_minor, 'XOF', 'session_full_capture', null, null,
            ));
            $mock->shouldNotReceive('create', 'confirm', 'notificationIdentity');
        });
        $this->mock(HostedCheckoutResolver::class, function ($mock) use ($reader): void {
            $mock->shouldReceive('forProvider')->with('synthetic-provider')->once()->andReturn($reader);
            $mock->shouldNotReceive('selected');
        });
        config(['finance-hosted-checkout.confirmation_enabled' => true, 'finance-provider-capture.automatic_finalize' => true]);
        Queue::fake();
        $job = new ConfirmHostedCheckoutJob($org->id, $reservation->id);
        $job->handle(app(RecheckHostedCheckout::class));
        $job->handle(app(RecheckHostedCheckout::class));
        Queue::assertPushed(CompleteHostedCheckoutCapture::class, 1);
        $completion = new CompleteHostedCheckoutCapture($org->id, $reservation->id);
        $completion->handle(app(ProcessHostedCheckoutCapture::class));
        $completion->handle(app(ProcessHostedCheckoutCapture::class));
        $this->assertDatabaseCount('hosted_checkout_capture_observations', 1);
        $this->assertDatabaseCount('provider_capture_postings', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('commerce_entitlement_grants', 1);
        Http::assertNothingSent();
    }

    private function fixedSessionFixture(string $slug): array
    {
        [$org, , $order, , $buyer, $reservation] = $this->fixedFixture($slug);
        Http::fake();
        Http::preventStrayRequests();
        $this->configuredClaim();
        $context = new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'sandbox');
        $identity = new CheckoutIdentity($context->provider, $context->merchant, $context->mode, 'synthetic-'.$slug.'-token');
        $creator = $this->mock(HostedCheckout::class, function ($mock) use ($context, $identity): void {
            $mock->shouldReceive('contextForCurrency')->with('XOF')->andReturn($context);
            $mock->shouldReceive('create')->once()->andReturn(new CheckoutSession($identity, 'https://checkout.example.test/session'));
            $mock->shouldNotReceive('confirm', 'confirmEvidence', 'notificationIdentity');
        });
        $this->useHostedCheckout($creator);
        $this->assertNotNull(app(DispatchHostedCheckout::class)->handle($org, $buyer, $order->orderId));

        return [$org, $reservation, $identity];
    }
}
