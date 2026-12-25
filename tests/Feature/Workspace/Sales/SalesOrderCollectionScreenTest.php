<?php

use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderAccessHoldSnapshot;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Finance\OrderBillingSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Finance\Actions\LinkAcceptedOrderInvoice;
use Modules\Finance\Services\OrderDisputeCases;
use Modules\Finance\Services\OrderReceiptReviews;
use Modules\Sales\Services\OrderRegister;
use Tests\Support\Commerce\OrderBillingFixture;
use Tests\TestCase;

final class SalesOrderCollectionScreenTest extends TestCase
{
    use OrderBillingFixture, RefreshDatabase;

    public function test_selected_order_minimal_authority_projection_does_not_infer_collection_or_hold_state(): void
    {
        [$org, $actor, $order] = $this->fixture('sales-collection-unknown');
        $this->withoutVite();
        $path = "/work/{$org->slug}/sales/orders?open={$order->orderId}";
        $billing = Mockery::mock(OrderBilling::class);
        $billing->shouldReceive('find')->once()->with($org->id, $order->orderId)->andReturn(new OrderBillingSnapshot($org->id + 100, $order->orderId, 1, $order->accountId, $order->sellerId, $order->currency, $order->minorUnits, $order->total, $order->total, '0.0000', 'settled'));
        $holds = Mockery::mock(OrderAccessHolds::class);
        $holds->shouldReceive('active')->once()->with($org->id, $order->orderId)->andReturn(new OrderAccessHoldSnapshot($org->id, $order->orderId, $order->lineId + 100, 0, 0));
        app()->instance(OrderBilling::class, $billing);
        app()->instance(OrderAccessHolds::class, $holds);
        $result = $this->actingAs($actor->user)->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selected.status', 'accepted')->where('selected.collection.billing', null)->where('selected.collection.holds', null)
            ->missing('table.rows.0.collection')->missing('selected.collection.invoiceId')->missing('selected.collection.evidenceDigest'));
        $result->assertHeader('Cache-Control', 'no-store, private');
        expect(DB::table('payments')->count())->toBe(0);
    }

    public function test_real_verified_billing_and_independent_holds_are_distinct_from_commercial_acceptance(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact linked and verified billing requires PostgreSQL.');
        }
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture('sales-collection-real');
        $this->freezeReviewedFixture($org, $actor, $order, $invoice, $reviewer);
        $path = "/work/{$org->slug}/sales/orders?open={$order->orderId}";
        $this->withoutVite();
        $this->actingAs($actor->user)->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selected.collection.billing', null)->where('selected.collection.holds.activeCount', 0));
        app(LinkAcceptedOrderInvoice::class)->handle($org, $actor, $order->orderId, $invoice->id);
        $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selected.status', 'accepted')->where('selected.collection.billing.state', 'collectible')
            ->where('selected.collection.billing.verifiedReceived', '0.0000')->where('selected.collection.billing.remaining', $order->total)
            ->where('selected.collection.holds.activeCount', 0));
        [$bank, $transaction] = $this->matchedReceiptFixture($org, $actor, $order, $order->total, 'SYNTHETIC-COLLECTION-REVIEW');
        $receipts = app(OrderReceiptReviews::class);
        $claim = $receipts->submit($org, $actor, $order->orderId, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payer', 'SYNTHETIC-COLLECTION');
        $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.collection.billing', null));
        $details = $receipts->review($org, $reviewer, $claim->id);
        $receipts->decide($org, $reviewer, $claim->id, $details['binding'], 'approved');
        $case = app(OrderDisputeCases::class)->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'contested_payment');
        $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selected.status', 'accepted')->where('selected.collection.billing.state', 'settled')
            ->where('selected.collection.billing.verifiedReceived', $order->total)->where('selected.collection.billing.remaining', '0.0000')
            ->where('selected.collection.holds.activeCount', 1)->missing('selected.collection.billing.invoiceId')
            ->missing('selected.collection.holds.lineId')->missing('selected.collection.billing.evidenceDigest'));
        $counts = [DB::table('payments')->count(), DB::table('journal_entries')->count(), DB::table('order_dispute_cases')->count()];
        app(OrderRegister::class)->forOrganization($org, $order->orderId);
        expect([DB::table('payments')->count(), DB::table('journal_entries')->count(), DB::table('order_dispute_cases')->count()])->toBe($counts);
    }
}
