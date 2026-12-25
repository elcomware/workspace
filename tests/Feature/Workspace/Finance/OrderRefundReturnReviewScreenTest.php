<?php

use App\Contracts\Finance\OrderAccessHolds;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Finance\Services\OrderRefundReservations;
use Tests\Support\Commerce\ManualRefundReturnFixture;
use Tests\TestCase;

final class OrderRefundReturnReviewScreenTest extends TestCase
{
    use ManualRefundReturnFixture, RefreshDatabase;

    public function test_return_review_requires_actual_matched_source_and_named_reviewer_and_only_records_evidence(): void
    {
        $this->withoutVite();
        [$org, $actor, $reviewer, $order, $invoice, $case, $receipt] = $this->refundFixture('return-screen-proof');
        $reservation = app(OrderRefundReservations::class)->submit($org, $actor, $case->id, $receipt->id, '200', '600', $reviewer->id, (string) Str::uuid());
        $base = "/work/{$org->slug}/finance/order-disputes";
        $url = $base."/refunds/{$reservation->id}/returns";
        $this->actingAs($actor->user);
        $this->postJson($url.'/sources', ['reference' => 'SYNTHETIC-RETURN-200'])->assertUnprocessable();
        config(['finance-refund-review.return_enabled' => true]);
        $this->postJson($url.'/sources', ['reference' => 'SYNTHETIC-RETURN-200'])->assertUnprocessable();
        app(OrderRefundReservations::class)->decide($org, $reviewer, $reservation->id, $reservation->binding, 'approved');
        [$bank, $transaction] = $this->matchedReturn($org, $actor, $order, '200', 'SYNTHETIC-RETURN-200');
        [, $wrong] = $this->matchedReturn($org, $actor, $order, '199', 'SYNTHETIC-WRONG-AMOUNT');
        $this->get($base.'?open='.$case->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.refund.net.gross', '600.0000')->where('selected.refund.net.returned', '0.0000')->where('selected.refund.net.net', '600.0000')->where('selected.refund.history.0.canRequestReturn', true)->missing('selected.refund.net.sources'));
        $this->postJson($url.'/sources', ['reference' => 'SYNTHETIC-WRONG-AMOUNT'])->assertOk()->assertJsonCount(0, 'sources');
        $sources = $this->postJson($url.'/sources', ['reference' => 'SYNTHETIC-RETURN-200'])->assertOk()->assertJsonCount(1, 'sources')->assertJsonPath('sources.0.amount', '200.0000')->assertJsonMissingPath('sources.0.bankId')->assertJsonMissingPath('sources.0.transactionId')->json('sources');
        $data = ['source' => $sources[0]['key'], 'request_id' => (string) Str::uuid(), 'reviewer_id' => $reviewer->id, 'payee' => 'Synthetic verified payee', 'evidence' => 'Synthetic independent evidence'];
        $this->postJson($url, [...$data, 'transaction_id' => $transaction->id])->assertUnprocessable();
        $this->postJson($url, [...$data, 'reviewer_id' => $actor->id])->assertUnprocessable();
        $payments = DB::table('payments')->count();
        $entries = DB::table('journal_entries')->count();
        $return = $this->postJson($url, $data)->assertCreated()->json('id');
        $this->postJson($url, $data)->assertCreated()->assertJsonPath('id', $return);
        $this->get($base.'?open='.$case->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.refund.net.returned', '0.0000')->where('selected.refund.history.0.returnReviews.0.status', 'pending')->where('selected.refund.history.0.canRequestReturn', false)->missing('selected.refund.history.0.returnReviews.0.evidence')->missing('selected.refund.history.0.returnReviews.0.payee')->missing('selected.refund.history.0.returnReviews.0.sourceReference'));
        $reviewUrl = $base."/returns/{$return}";
        $this->getJson($reviewUrl.'/review')->assertNotFound();
        $this->actingAs($reviewer->user);
        $handle = $this->getJson($reviewUrl.'/review')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('payee', 'Synthetic verified payee')->assertJsonPath('evidence', 'Synthetic independent evidence')->assertJsonPath('sourceReference', 'SYNTHETIC-RETURN-200')->assertJsonMissingPath('binding')->assertJsonMissingPath('receiptId')->assertJsonPath('canApprove', true)->json('reviewHandle');
        $this->postJson($reviewUrl.'/decision', ['review' => $handle, 'outcome' => 'refunded'])->assertUnprocessable();
        $this->postJson($reviewUrl.'/decision', ['review' => $handle, 'outcome' => 'approved'])->assertOk()->assertJsonPath('outcome', 'approved');
        $this->get($base.'?open='.$case->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.refund.net.gross', '600.0000')->where('selected.refund.net.returned', '200.0000')->where('selected.refund.net.net', '400.0000')->where('selected.refund.history.0.returnReviews.0.status', 'verified')->where('selected.refund.history.0.canRequestReturn', false));
        expect(DB::table('payments')->count())->toBe($payments);
        expect(DB::table('journal_entries')->count())->toBe($entries);
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(1);
        $this->assertDatabaseCount('order_refund_adjustments', 1);
    }
}
