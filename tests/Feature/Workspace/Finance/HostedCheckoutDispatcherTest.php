<?php

use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\CheckoutIdentity;
use App\Contracts\Commerce\CheckoutRequest;
use App\Contracts\Commerce\CheckoutSession;
use App\Contracts\Commerce\CheckoutUnavailable;
use App\Contracts\Commerce\HostedCheckout;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Finance\Actions\DispatchHostedCheckout;
use Modules\Finance\Actions\PrepareHostedCheckoutRelease;
use Modules\Finance\Services\CheckoutReadinessState;
use Tests\Support\Commerce\HostedCheckoutFileFixture;
use Tests\TestCase;

/** All provider responses are local test doubles; no real provider, secret or payment instrument. */
final class HostedCheckoutDispatcherTest extends TestCase
{
    use DatabaseTruncation, HostedCheckoutFileFixture;

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->truncateDatabaseTables();
        }
        parent::tearDown();
    }

    public function test_verified_digital_file_uses_one_committed_fresh_permit_then_protected_fake_session(): void
    {
        [$org, $buyer, $order, $reservation] = $this->fileFixture('dispatcher-digital-file');
        expect(app(PrepareHostedCheckoutRelease::class)->handle($org, $buyer, $order->orderId))->toBe(CheckoutReadinessState::Ready);
        $context = new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'sandbox');
        $otherName = 'checkout_dispatch_test_connection';
        $default = DB::getDefaultConnection();
        config(['database.connections.'.$otherName => config('database.connections.'.$default)]);
        $other = DB::connection($otherName);
        expect(DB::selectOne('SELECT pg_backend_pid() AS pid')->pid)->not->toBe($other->selectOne('SELECT pg_backend_pid() AS pid')->pid);
        $fake = $this->mock(HostedCheckout::class, function ($mock) use ($context, $reservation, $other): void {
            $mock->shouldReceive('contextForCurrency')->with('XOF')->andReturn($context);
            $mock->shouldReceive('create')->once()->andReturnUsing(function (CheckoutRequest $request, CheckoutContext $pinned) use ($context, $reservation, $other): CheckoutSession {
                expect(DB::transactionLevel())->toBe(0);
                expect($pinned)->toEqual($context)->and($request->reference)->toBe($reservation->reference)->and($request->amountMinor)->toBe(1350)->and($request->currency)->toBe('XOF');
                $claim = $other->table('hosted_checkout_dispatch_claims')->where('reservation_id', $reservation->id)->sole();
                expect($other->table('hosted_checkout_dispatch_preflights')->where('claim_id', $claim->id)->sole()->release_readiness_id)->not->toBeNull();
                expect($other->table('hosted_checkout_reservations')->where('id', $reservation->id)->value('state'))->toBe('dispatching');

                return new CheckoutSession(new CheckoutIdentity($pinned->provider, $pinned->merchant, $pinned->mode, 'synthetic-dispatch-token'), 'https://checkout.example.test/session');
            });
            $mock->shouldNotReceive('confirm', 'notificationIdentity');
        });
        $this->useHostedCheckout($fake);
        $dispatcher = app(DispatchHostedCheckout::class);
        try {
            expect(DB::transaction(fn () => $dispatcher->handle($org, $buyer, $order->orderId)))->toBeNull();
            $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 0);
            $locator = $dispatcher->handle($org, $buyer, $order->orderId);
            $this->assertNotNull($locator);
            expect($locator->reservationId)->toBe($reservation->id)->and($reservation->refresh()->state)->toBe('session_ready');
            expect($dispatcher->handle($org, $buyer, $order->orderId))->toBeNull();
            $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 1);
            $this->assertDatabaseCount('hosted_checkout_sessions', 1);
            $this->assertDatabaseCount('payments', 0);
            Http::assertNothingSent();
        } finally {
            DB::purge($otherName);
        }
    }

    public function test_ambiguous_fake_provider_failure_is_held_and_never_retried(): void
    {
        [$org, , $order, , $buyer, $reservation] = $this->fixedFixture('dispatcher-ambiguous');
        Http::fake();
        Http::preventStrayRequests();
        $this->configuredClaim();
        $context = new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'sandbox');
        $fake = $this->mock(HostedCheckout::class, function ($mock) use ($context): void {
            $mock->shouldReceive('contextForCurrency')->with('XOF')->andReturn($context);
            $mock->shouldReceive('create')->once()->andThrow(new CheckoutUnavailable('Synthetic ambiguous external outcome.'));
            $mock->shouldNotReceive('confirm', 'notificationIdentity');
        });
        $this->useHostedCheckout($fake);
        $dispatcher = app(DispatchHostedCheckout::class);
        expect($dispatcher->handle($org, $buyer, $order->orderId))->toBeNull();
        expect($reservation->refresh()->state)->toBe('uncertain');
        expect($dispatcher->handle($org, $buyer, $order->orderId))->toBeNull();
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 1);
        $this->assertDatabaseCount('hosted_checkout_sessions', 0);
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
    }

    public function test_changed_selected_context_after_commit_never_calls_create(): void
    {
        [$org, , $order, , $buyer, $reservation] = $this->fixedFixture('dispatcher-changed-provider');
        $this->configuredClaim();
        $context = new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'sandbox');
        $changed = new CheckoutContext('other-synthetic-provider', 'other-merchant', 'sandbox');
        $fake = $this->mock(HostedCheckout::class, function ($mock) use ($context, $changed): void {
            $mock->shouldReceive('contextForCurrency')->with('XOF')->twice()->andReturn($context, $changed);
            $mock->shouldNotReceive('create', 'confirm', 'notificationIdentity');
        });
        $this->useHostedCheckout($fake);
        expect(app(DispatchHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        expect($reservation->refresh()->state)->toBe('uncertain');
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 1);
        $this->assertDatabaseCount('hosted_checkout_sessions', 0);
        $this->assertDatabaseCount('payments', 0);
    }
}
