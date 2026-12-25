<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\CheckoutUnavailable;
use App\Contracts\Commerce\HostedCheckout;
use App\Contracts\Commerce\NullHostedCheckout;
use App\Contracts\Finance\NullOrderBilling;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Finance\OrderBillingSnapshot;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Finance\Actions\LinkAcceptedOrderInvoice;
use Modules\Finance\Actions\ReserveHostedCheckout;
use Modules\Finance\Services\OrderReceiptReviews;
use Tests\Support\Commerce\HostedCheckoutResolverFixture;
use Tests\Support\Commerce\OrderBillingFixture;
use Tests\TestCase;

final class HostedCheckoutReservationTest extends TestCase
{
    use HostedCheckoutResolverFixture;
    use OrderBillingFixture;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Http::preventStrayRequests();
    }

    public function test_missing_finance_authority_fails_closed_without_provider_selection(): void
    {
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic no authority', 'checkout-no-authority', 'XOF');
        $actor = Membership::query()->where('organization_id', $org->id)->sole();
        $this->app->instance(OrderBilling::class, new NullOrderBilling);
        $this->mock(AcceptedOrders::class, fn ($mock) => $mock->shouldNotReceive('find'));
        $this->useHostedCheckout($this->mock(HostedCheckout::class, fn ($mock) => $mock->shouldNotReceive('contextForCurrency', 'create', 'confirm', 'notificationIdentity')));
        expect(fn () => app(ReserveHostedCheckout::class)->handle($org, $actor, 999999))->toThrow(CheckoutUnavailable::class);
        $this->assertDatabaseCount('hosted_checkout_reservations', 0);
        Http::assertNothingSent();
    }

    /** @return array{Organization,Membership,AcceptedOrderSnapshot} */
    private function boundFixture(string $slug): array
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact collectible authority requires PostgreSQL.');
        }
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture($slug);
        $this->freezeReviewedFixture($org, $actor, $order, $invoice, $reviewer);
        app(LinkAcceptedOrderInvoice::class)->handle($org, $actor, $order->orderId, $invoice->id);

        return [$org, $actor, $order];
    }

    private function fakeContext(?CheckoutContext $context): void
    {
        $this->useHostedCheckout($this->mock(HostedCheckout::class, function ($mock) use ($context): void {
            $mock->shouldReceive('contextForCurrency')->with('XOF')->andReturn($context);
            $mock->shouldNotReceive('create', 'confirm', 'notificationIdentity');
        }));
    }

    public function test_reservation_is_exact_idempotent_and_not_a_payment(): void
    {
        [$org, $actor, $order] = $this->boundFixture('checkout-exact');
        $this->fakeContext(new CheckoutContext('synthetic-provider', 'merchant-fixture', 'sandbox'));
        $action = app(ReserveHostedCheckout::class);
        $record = $action->handle($org, $actor, $order->orderId);
        $repeat = $action->handle($org, $actor, $order->orderId);
        $billing = app(OrderBilling::class)->find($org->id, $order->orderId);
        expect($record->id)->toBe($repeat->id)
            ->and($record->organization_id)->toBe($org->id)
            ->and($record->order_id)->toBe($order->orderId)
            ->and($record->invoice_id)->toBe($billing?->invoiceId)
            ->and($record->order_line_id)->toBe($order->lineId)
            ->and($record->purchase_policy_id)->toBe($order->purchasePolicyId)
            ->and($record->publication_hash)->toBe($order->publicationHash)
            ->and($record->provider)->toBe('synthetic-provider')
            ->and($record->merchant)->toBe('merchant-fixture')
            ->and($record->mode)->toBe('sandbox')
            ->and($record->currency)->toBe('XOF')
            ->and($record->minor_units)->toBe(0)
            ->and($record->amount)->toBe('1126.0000')
            ->and($record->amount_minor)->toBe(1126)
            ->and($record->state)->toBe('reserved')
            ->and($record->reference)->toMatch('/^[A-Za-z0-9_-]{8,128}$/D')
            ->and($record->reference)->not->toBe($order->reference);
        expect($record->toArray())->not->toHaveKey('merchant')->not->toHaveKey('reference');
        $this->assertDatabaseCount('hosted_checkout_reservations', 1);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('allocations', 0);
        $this->assertDatabaseCount('verified_receipts', 0);
        $this->assertDatabaseCount('journal_entries', 0);
        expect(DB::table('audit_events')->where('organization_id', $org->id)->where('action', 'finance.checkout.reserved')->count())->toBe(1);
        Http::assertNothingSent();
    }

    public function test_disabled_provider_and_changed_context_never_replace_a_slot(): void
    {
        [$org, $actor, $order] = $this->boundFixture('checkout-context');
        $this->useHostedCheckout(new NullHostedCheckout);
        expect(fn () => app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId))->toThrow(CheckoutUnavailable::class);
        $this->assertDatabaseCount('hosted_checkout_reservations', 0);
        $this->fakeContext(new CheckoutContext('synthetic-provider', 'merchant-fixture', 'sandbox'));
        $first = app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId);
        $this->fakeContext(new CheckoutContext('other-provider', 'other-merchant', 'live'));
        expect(fn () => app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId))->toThrow(CheckoutUnavailable::class);
        $this->assertDatabaseCount('hosted_checkout_reservations', 1);
        expect($first->refresh()->provider)->toBe('synthetic-provider')->and($first->mode)->toBe('sandbox');
        Http::assertNothingSent();
    }

    public function test_revoked_and_foreign_actors_cannot_reserve_or_replay(): void
    {
        [$org, $actor, $order] = $this->boundFixture('checkout-permission');
        $worker = app(OrganizationProvisioning::class)->addMember($org, User::factory()->create(), 'Synthetic worker', 'member', $actor);
        $other = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other tenant', 'checkout-foreign', 'XOF');
        $otherActor = Membership::query()->where('organization_id', $other->id)->sole();
        $this->useHostedCheckout($this->mock(HostedCheckout::class, fn ($mock) => $mock->shouldNotReceive('contextForCurrency', 'create', 'confirm', 'notificationIdentity')));
        expect(fn () => app(ReserveHostedCheckout::class)->handle($org, $worker, $order->orderId))->toThrow(AuthorizationException::class);
        expect(fn () => app(ReserveHostedCheckout::class)->handle($org, $otherActor, $order->orderId))->toThrow(AuthorizationException::class);
        expect(fn () => app(ReserveHostedCheckout::class)->handle($other, $otherActor, $order->orderId))->toThrow(CheckoutUnavailable::class);
        $this->assertDatabaseCount('hosted_checkout_reservations', 0);
        $this->fakeContext(new CheckoutContext('synthetic-provider', 'merchant-fixture', 'sandbox'));
        app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId);
        $actor->update(['status' => 'suspended']);
        expect(fn () => app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId))->toThrow(AuthorizationException::class);
        $this->assertDatabaseCount('hosted_checkout_reservations', 1);
        Http::assertNothingSent();
    }

    public function test_inconsistent_billing_or_lost_collectibility_cannot_reserve_or_replay(): void
    {
        [$org, $actor, $order] = $this->boundFixture('checkout-lost-authority');
        $billing = app(OrderBilling::class)->find($org->id, $order->orderId);
        $this->assertNotNull($billing);
        $this->mock(OrderBilling::class, function ($mock) use ($org, $order, $billing): void {
            $mock->shouldReceive('lock')->with($org->id, $order->orderId)->andReturn(new OrderBillingSnapshot(
                $org->id, $order->orderId, $billing->invoiceId, $order->accountId, $order->sellerId, 'XOF', 0,
                $order->total, '0.0000', '1125.0000', 'collectible',
            ));
        });
        $this->useHostedCheckout($this->mock(HostedCheckout::class, fn ($mock) => $mock->shouldNotReceive('contextForCurrency', 'create', 'confirm', 'notificationIdentity')));
        expect(fn () => app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId))->toThrow(CheckoutUnavailable::class);
        $this->assertDatabaseCount('hosted_checkout_reservations', 0);
        $this->app->forgetInstance(OrderBilling::class);
        $this->fakeContext(new CheckoutContext('synthetic-provider', 'merchant-fixture', 'sandbox'));
        app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId);
        $this->app->instance(OrderBilling::class, new NullOrderBilling);
        expect(fn () => app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId))->toThrow(CheckoutUnavailable::class);
        $this->assertDatabaseCount('hosted_checkout_reservations', 1);
        Http::assertNothingSent();
    }

    public function test_pending_manual_claim_holds_reservation_and_verified_partial_sets_exact_remaining(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact collectible authority requires PostgreSQL.');
        }
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture('checkout-partial');
        $this->freezeReviewedFixture($org, $actor, $order, $invoice, $reviewer);
        app(LinkAcceptedOrderInvoice::class)->handle($org, $actor, $order->orderId, $invoice->id);
        [$bank, $transaction] = $this->matchedReceiptFixture($org, $actor, $order, '600.0000', 'SYNTHETIC-PARTIAL-RESERVATION');
        $receipts = app(OrderReceiptReviews::class);
        $claim = $receipts->submit($org, $actor, $order->orderId, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payer', 'SYNTHETIC-REVIEWED-PARTIAL');
        $this->useHostedCheckout($this->mock(HostedCheckout::class, fn ($mock) => $mock->shouldNotReceive('contextForCurrency', 'create', 'confirm', 'notificationIdentity')));
        expect(fn () => app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId))->toThrow(CheckoutUnavailable::class);
        $this->assertDatabaseCount('hosted_checkout_reservations', 0);
        $review = $receipts->review($org, $reviewer, $claim->id);
        $receipts->decide($org, $reviewer, $claim->id, $review['binding'], 'approved');
        $this->fakeContext(new CheckoutContext('synthetic-provider', 'merchant-fixture', 'sandbox'));
        $reservation = app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId);
        expect($reservation->order_total)->toBe('1126.0000')->and($reservation->verified_received)->toBe('600.0000')
            ->and($reservation->amount)->toBe('526.0000')->and($reservation->amount_minor)->toBe(526);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('verified_receipts', 1);
        $this->assertDatabaseCount('allocations', 1);

        // No provider dispatch exists yet. Independently verified subsequent bank funds may settle the invoice.
        // They must invalidate any replay of the now stale reservation, not create another slot.
        [$bank, $transaction] = $this->matchedReceiptFixture($org, $actor, $order, '526.0000', 'SYNTHETIC-SETTLED-RESERVATION');
        $claim = $receipts->submit($org, $actor, $order->orderId, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payer', 'SYNTHETIC-REVIEWED-REST');
        expect(fn () => app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId))->toThrow(CheckoutUnavailable::class);
        $review = $receipts->review($org, $reviewer, $claim->id);
        $receipts->decide($org, $reviewer, $claim->id, $review['binding'], 'approved');
        expect(app(OrderBilling::class)->find($org->id, $order->orderId)?->state)->toBe('settled');
        expect(fn () => app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId))->toThrow(CheckoutUnavailable::class);
        $this->assertDatabaseCount('hosted_checkout_reservations', 1);
        expect($reservation->refresh()->state)->toBe('reserved')->and($reservation->amount_minor)->toBe(526);
        $this->assertDatabaseCount('payments', 2);
        Http::assertNothingSent();
    }

    public function test_database_refuses_duplicate_slot_and_wrong_order_invoice_pair(): void
    {
        [$org, $actor, $order] = $this->boundFixture('checkout-db-constraints');
        $this->fakeContext(new CheckoutContext('synthetic-provider', 'merchant-fixture', 'sandbox'));
        app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId);
        $row = (array) DB::table('hosted_checkout_reservations')->sole();
        unset($row['id']);
        $row['reference'] = 'synthetic-other-reference';
        expect(fn () => DB::transaction(fn () => DB::table('hosted_checkout_reservations')->insert($row)))->toThrow(QueryException::class);
        $row['order_id'] = 999999999;
        $row['invoice_id'] = 999999999;
        expect(fn () => DB::transaction(fn () => DB::table('hosted_checkout_reservations')->insert($row)))->toThrow(QueryException::class);
        $this->assertDatabaseCount('hosted_checkout_reservations', 1);
        expect(fn () => DB::transaction(fn () => DB::table('hosted_checkout_reservations')->update(['amount_minor' => 1])))->toThrow(QueryException::class);
        expect(fn () => DB::transaction(fn () => DB::table('hosted_checkout_reservations')->update(['state' => 'paid'])))->toThrow(QueryException::class);
        expect(fn () => DB::transaction(fn () => DB::table('hosted_checkout_reservations')->update(['order_total' => '1126.5000', 'verified_received' => '0.5000'])))->toThrow(QueryException::class);
        Http::assertNothingSent();
    }
}
