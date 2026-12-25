<?php

use App\Contracts\Commerce\BuyerCheckout;
use App\Contracts\Commerce\BuyerCheckoutDestination;
use App\Contracts\Commerce\CheckoutConfirmation;
use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\CheckoutIdentity;
use App\Contracts\Commerce\CheckoutRequest;
use App\Contracts\Commerce\CheckoutSession;
use App\Contracts\Commerce\CheckoutStatus;
use App\Contracts\Commerce\HostedCheckout;
use App\Contracts\Commerce\HostedCheckoutBrowserDestination;
use App\Contracts\Commerce\HostedCheckoutResolver;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Commerce\HostedCheckoutFileFixture;
use Tests\TestCase;

final class BuyerCheckoutRequestTest extends TestCase
{
    use DatabaseTruncation,HostedCheckoutFileFixture;

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->truncateDatabaseTables();
        }
        parent::tearDown();
    }

    public function test_explicit_buyer_request_queues_once_and_only_current_ready_session_can_redirect(): void
    {
        [$org,$buyer,$order,$reservation] = $this->fileFixture('buyer-checkout-request');
        config(['app.public_site_organization' => $org->slug, 'workspace.commerce_order_review' => true]);
        $path = '/portal/commerce/orders/'.$order->reference.'/payment';
        $this->withoutVite()->actingAs($buyer);
        $boundary = app(BuyerCheckout::class);
        expect($boundary->read($org, $buyer, $order->orderId)?->canStart)->toBeFalse();
        expect($boundary->start($org, $buyer, $order->orderId))->toBeNull();
        config(['finance-hosted-checkout.buyer_enabled' => true, 'finance-hosted-checkout.buyer_release_seconds' => 120]);
        $context = new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'sandbox');
        $fake = Mockery::mock(HostedCheckout::class, HostedCheckoutBrowserDestination::class);
        $fake->shouldReceive('contextForCurrency')->with('XOF')->andReturn($context);
        $fake->shouldReceive('supportsBrowserDestination')->with($context)->andReturn(true);
        $fake->shouldReceive('browserDestination')->andReturnUsing(fn (CheckoutIdentity $identity) => $identity->externalReference === 'synthetic-buyer-checkout-token' ? 'https://checkout.example.test/selected-session' : null);
        $fake->shouldReceive('create')->once()->andReturnUsing(function (CheckoutRequest $request, CheckoutContext $pinned) use ($context, $reservation): CheckoutSession {
            expect(DB::transactionLevel())->toBe(0);
            expect($pinned)->toEqual($context)->and($request->reference)->toBe($reservation->reference)->and($request->amountMinor)->toBe(1350);

            return new CheckoutSession(new CheckoutIdentity($pinned->provider, $pinned->merchant, $pinned->mode, 'synthetic-buyer-checkout-token'), 'https://checkout.example.test/selected-session');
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
        $boundary = app(BuyerCheckout::class);
        expect($boundary->read($org, $buyer, $order->orderId)?->canStart)->toBeTrue();
        $this->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('portal/commerce-payment')->where('payment.startUrl', $path.'/start')->where('payment.redirectUrl', null));
        $this->post($path.'/start', ['amount' => '1', 'provider' => 'untrusted'])->assertRedirect($path);
        expect($boundary->start($org, $buyer, $order->orderId)?->state)->toBe('preparing');
        $this->assertDatabaseCount('hosted_checkout_buyer_requests', 1);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 0);
        expect($reservation->refresh()->state)->toBe('reserved');
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'commerce_checkout_database', '--queue' => 'commerce-checkout', '--once' => true]));
        expect($reservation->refresh()->state)->toBe('session_ready');
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 1);
        $this->assertDatabaseCount('hosted_checkout_sessions', 1);
        $ready = $boundary->read($org, $buyer, $order->orderId);
        expect($ready?->state)->toBe('ready')->and($ready->canRedirect)->toBeTrue()->and($ready->canStart)->toBeFalse();
        $this->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('payment.startUrl', null)->where('payment.redirectUrl', $path.'/continue')->missing('payment.hostedUrl'));
        $session = DB::table('hosted_checkout_sessions')->where('reservation_id', $reservation->id)->first();
        DB::table('hosted_checkout_sessions')->where('reservation_id', $reservation->id)->update(['hosted_url' => encrypt('https://checkout.example.test/other-session', false)]);
        expect($boundary->redirect($org, $buyer, $order->orderId))->toBeNull();
        DB::table('hosted_checkout_sessions')->where('reservation_id', $reservation->id)->update(['hosted_url' => $session->hosted_url, 'hosted_url_binding' => null]);
        expect($boundary->redirect($org, $buyer, $order->orderId))->toBeNull();
        DB::table('hosted_checkout_sessions')->where('reservation_id', $reservation->id)->update(['hosted_url_binding' => $session->hosted_url_binding]);
        expect(json_encode(new BuyerCheckoutDestination('https://checkout.example.test/selected-session')))->toBe('[]');
        $this->post($path.'/continue', ['return_url' => 'https://untrusted.example.test/'])->assertRedirect('https://checkout.example.test/selected-session')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get('/portal/commerce/return?status=paid&token=unverified')->assertRedirect($path);
        $this->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('payment.state', 'confirmation_pending')->where('payment.redirectUrl', null));
        expect($boundary->redirect($org, $buyer, $order->orderId))->toBeNull();
        $this->post($path.'/continue')->assertNotFound();
        $other = User::factory()->create();
        $this->actingAs($other);
        expect($boundary->redirect($org, $other, $order->orderId))->toBeNull();
        expect($boundary->start($org, $other, $order->orderId))->toBeNull();
        $this->post($path.'/refresh')->assertNotFound();
        $this->actingAs($buyer);
        $this->travel(121)->seconds();
        expect($boundary->redirect($org, $buyer, $order->orderId))->toBeNull();
        $this->assertDatabaseCount('payments', 0);
        config(['finance-hosted-checkout.confirmation_enabled' => true, 'finance-provider-capture.automatic_finalize' => true, 'queue.default' => 'database']);
        $this->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('payment.refreshUrl', $path.'/refresh')->where('payment.redirectUrl', null));
        $this->post($path.'/refresh', ['status' => 'paid', 'token' => 'untrusted'])->assertRedirect($path);
        $this->assertDatabaseCount('hosted_checkout_capture_observations', 0);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'commerce_checkout_database', '--queue' => 'commerce-checkout', '--once' => true]));
        $this->assertDatabaseCount('hosted_checkout_capture_observations', 1);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'default', '--once' => true]));
        $this->assertDatabaseCount('provider_capture_postings', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('commerce_entitlement_grants', 1);
        $this->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('payment.state', 'verified_paid')->where('payment.refreshUrl', null)->where('payment.redirectUrl', null));
        Http::assertNothingSent();
    }
}
