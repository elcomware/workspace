<?php

use App\Contracts\Finance\OrderBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Commerce\OrderBillingFixture;
use Tests\TestCase;

final class OrderReceiptReviewScreenTest extends TestCase
{
    use OrderBillingFixture, RefreshDatabase;

    public function test_staff_can_link_submit_and_independently_review_existing_receipt(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact collectible amounts require PostgreSQL.');
        }
        $this->withoutVite();
        [$org, $requester, $order, $invoice, $reviewer] = $this->fixture('synthetic-receipt-ui');
        $this->freezeReviewedFixture($org, $requester, $order, $invoice, $reviewer);
        $route = "/work/{$org->slug}/finance/order-receipts";

        $this->actingAs($requester->user)->getJson($route.'/orders')->assertOk()
            ->assertJsonPath('orders.0.id', $order->orderId)
            ->assertJsonPath('orders.0.linked', false);
        $this->getJson($route."/orders/{$order->orderId}/options")->assertOk()
            ->assertJsonPath('candidates.0.id', $invoice->id);
        $this->postJson($route.'/link', ['order_id' => $order->orderId, 'invoice_id' => $invoice->id])->assertCreated();
        [$bank, $transaction] = $this->matchedReceiptFixture($org, $requester, $order, '600.0000', 'SYNTHETIC-RECEIPT-UI');
        $source = $this->postJson($route."/orders/{$order->orderId}/sources", ['reference' => 'SYNTHETIC-RECEIPT-UI']);
        $source->assertOk()->assertJsonPath('sources.0.id', $transaction->id)->assertDontSee('SYNTHETIC-RECEIPT-UI');

        $submission = ['order_id' => $order->orderId, 'bank_id' => $bank->id, 'transaction_id' => $transaction->id,
            'reviewer_id' => $reviewer->id, 'payer' => 'Synthetic private payer', 'evidence' => 'SYNTHETIC-PRIVATE-EVIDENCE'];
        $id = $this->postJson($route, $submission)->assertCreated()->assertJsonPath('status', 'pending')->json('id');
        expect(DB::table('payments')->count())->toBe(0);
        $this->get($route.'?open='.$id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page->component('finance/order-receipts')
                ->has('table.rows', 1)->where('selected.status', 'pending')->where('selected.canReview', false)
                ->missing('selected.payer')->missing('selected.evidence'))
            ->assertDontSee('SYNTHETIC-PRIVATE-EVIDENCE')->assertDontSee('Synthetic private payer');

        $this->getJson($route."/{$id}/review")->assertNotFound();
        $this->actingAs($reviewer->user)->get($route.'?open='.$id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('finance/order-receipts')
                ->where('selected.canReview', true)->missing('selected.payer')->missing('selected.evidence'))
            ->assertDontSee('SYNTHETIC-PRIVATE-EVIDENCE');
        $details = $this->getJson($route."/{$id}/review")->assertOk()
            ->assertJsonPath('payer', 'Synthetic private payer')
            ->assertJsonPath('evidence', 'SYNTHETIC-PRIVATE-EVIDENCE')
            ->assertJsonPath('sourceStillMatches', true)
            ->assertJsonPath('sourceReference', 'SYNTHETIC-RECEIPT-UI');
        $this->postJson($route."/{$id}/decision", ['binding' => $details->json('binding'), 'decision' => 'approved'])
            ->assertOk()->assertJsonPath('status', 'approved');
        expect(app(OrderBilling::class)->find($org->id, $order->orderId)?->verifiedReceived)->toBe('600.0000');
        expect(DB::table('payments')->count())->toBe(1);
        expect(json_encode(DB::table('audit_events')->get(), JSON_THROW_ON_ERROR))->not->toContain('SYNTHETIC-PRIVATE-EVIDENCE');
        $this->get($route.'?open='.$id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('finance/order-receipts')
                ->where('selected.status', 'approved')->where('selected.canReview', false));
    }
}
