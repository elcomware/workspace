<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Finance\OrderAccessHolds;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Finance\Actions\LinkAcceptedOrderInvoice;
use Modules\Finance\Services\OrderDisputeCases;
use Modules\Finance\Services\OrderRefundReservations;
use Tests\Support\Commerce\ManualRefundFixture;
use Tests\TestCase;

final class OrderDisputeReviewScreenTest extends TestCase
{
    use ManualRefundFixture, RefreshDatabase;

    public function test_empty_register_is_metadata_only_and_requires_finance_permission(): void
    {
        [$org, $actor] = $this->fixture('dispute-ui-empty');
        $this->withoutVite();
        $url = "/work/{$org->slug}/finance/order-disputes";
        $this->actingAs($actor->user)->get($url)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('finance/order-disputes')->has('table.rows', 0)->where('selected', null));
        $ordinary = app(OrganizationProvisioning::class)->addMember($org, User::factory()->create(), 'Synthetic ordinary worker', 'member', $actor);
        $this->actingAs($ordinary->user)->get($url)->assertForbidden();
    }

    public function test_real_independent_dispute_cases_dismiss_only_one_hold_and_keep_another_active(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact dispute and linked billing require PostgreSQL.');
        }
        $this->withoutVite();
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture('dispute-ui-workflow');
        $this->freezeReviewedFixture($org, $actor, $order, $invoice, $reviewer);
        app(LinkAcceptedOrderInvoice::class)->handle($org, $actor, $order->orderId, $invoice->id);
        $base = "/work/{$org->slug}/finance/order-disputes";

        $this->actingAs($actor->user)->getJson($base.'/orders?search='.urlencode($invoice->reference))->assertOk()
            ->assertJsonPath('orders.0.id', $order->orderId)->assertJsonPath('orders.0.invoice', $invoice->reference);
        $this->getJson($base."/orders/{$order->orderId}/options")->assertOk()
            ->assertJsonPath('activeHolds', 0)->assertJsonPath('reviewers.0.id', $reviewer->id);
        $request = ['order_id' => $order->orderId, 'reviewer_id' => $reviewer->id, 'request_id' => (string) Str::uuid(), 'reason' => 'source_discrepancy'];
        $this->postJson($base, [...$request, 'amount' => '1'])->assertUnprocessable();
        expect(DB::table('order_dispute_cases')->count())->toBe(0);
        $one = $this->postJson($base, $request)->assertCreated()->json('id');
        $this->postJson($base, $request)->assertCreated()->assertJsonPath('id', $one);
        $two = $this->postJson($base, [...$request, 'request_id' => (string) Str::uuid(), 'reason' => 'possible_duplicate'])->assertCreated()->json('id');
        expect($one)->not->toBe($two);
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(2);
        expect(DB::table('payments')->count())->toBe(0);

        $this->get($base.'?open='.$one)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page->component('finance/order-disputes')->has('table.rows', 2)
                ->where('selected.status', 'pending')->where('selected.activeHolds', 2)->where('selected.canReview', false)
                ->missing('selected.reason')->missing('selected.binding')->missing('selected.source_binding')
                ->missing('table.rows.0.reason')->missing('table.rows.0.binding'));
        $this->getJson($base."/{$one}/review")->assertNotFound();

        $this->actingAs($reviewer->user)->get($base.'?open='.$one)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('selected.canReview', true)->missing('selected.reason'));
        $details = $this->getJson($base."/{$one}/review")->assertOk()
            ->assertJsonPath('reason', 'source_discrepancy')->assertJsonPath('activeHolds', 2)->assertJsonMissingPath('binding')->assertJsonMissingPath('source_binding');
        $this->postJson($base."/{$one}/decision", ['review' => $details->json('reviewHandle'), 'outcome' => 'dismiss'])->assertOk()->assertJsonPath('outcome', 'dismiss');
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(1);

        $second = $this->getJson($base."/{$two}/review")->assertOk()->assertJsonPath('reason', 'possible_duplicate')->assertJsonPath('activeHolds', 1);
        $this->postJson($base."/{$two}/decision", ['review' => $second->json('reviewHandle'), 'outcome' => 'continue_hold'])->assertOk()->assertJsonPath('outcome', 'continue_hold');
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(1);
        $this->get($base.'?open='.$two)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selected.status', 'continued')->where('selected.activeHolds', 1)->where('selected.canReview', false)
            ->where('counts.dismissed', 1)->where('counts.continued', 1));
        expect(DB::table('payments')->count())->toBe(0)
            ->and(DB::table('journal_entries')->count())->toBe(0);
    }

    public function test_continued_case_release_screen_requires_independent_review_and_opaque_witness(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact continued release requires PostgreSQL.');
        }
        $this->withoutVite();
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture('dispute-release-ui');
        $this->freezeReviewedFixture($org, $actor, $order, $invoice, $reviewer);
        app(LinkAcceptedOrderInvoice::class)->handle($org, $actor, $order->orderId, $invoice->id);
        $service = app(OrderDisputeCases::class);
        $case = $service->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'source_discrepancy');
        $service->decide($org, $reviewer, $case->id, $case->binding, 'continue_hold');
        $base = "/work/{$org->slug}/finance/order-disputes";
        $url = $base."/{$case->id}/release";
        $this->actingAs($actor->user)->get($base.'?open='.$case->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selected.status', 'continued')->where('selected.release.canRequest', true)->where('selected.release.latest', null));
        $this->getJson($url.'/options')->assertOk()->assertJsonPath('reviewers.0.id', $reviewer->id)->assertJsonMissingPath('binding');
        $input = ['request_id' => (string) Str::uuid(), 'reviewer_id' => $reviewer->id, 'reason' => 'evidence_reconciled'];
        $this->postJson($url, [...$input, 'amount' => '1'])->assertUnprocessable();
        $id = $this->postJson($url, $input)->assertCreated()->json('id');
        $this->get($base.'?open='.$case->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selected.release.latest.status', 'pending')->where('selected.release.canRequest', false)
            ->where('selected.release.latest.canReview', false)->missing('selected.release.latest.reason')->missing('selected.release.latest.binding'));
        $reviewUrl = $base."/releases/{$id}";
        $this->getJson($reviewUrl.'/review')->assertNotFound();
        $this->actingAs($reviewer->user)->getJson($reviewUrl.'/review')->assertOk()
            ->assertJsonPath('reason', 'evidence_reconciled')->assertJsonPath('canApprove', true)->assertJsonMissingPath('binding')
            ->assertJsonMissingPath('case_binding');
        $handle = session()->get('finance.dispute_release_review')['handle'];
        $this->postJson($reviewUrl.'/decision', ['review' => str_repeat('x', 40), 'outcome' => 'approved'])->assertUnprocessable();
        $this->postJson($reviewUrl.'/decision', ['review' => $handle, 'outcome' => 'approved'])->assertOk()->assertJsonPath('outcome', 'approved');
        $this->get($base.'?open='.$case->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selected.status', 'released')->where('selected.activeHolds', 0)->where('selected.release.latest.status', 'approved')->where('counts.released', 1));
        expect(DB::table('payments')->count())->toBe(0)->and(DB::table('journal_entries')->count())->toBe(0);
    }

    public function test_active_refund_reservation_blocks_release_action_and_approval_in_staff_screen(): void
    {
        [$org, $actor, $reviewer, $order, , $case, $receipt] = $this->refundFixture('dispute-release-ui-refund-guard');
        $this->withoutVite();
        $service = app(OrderDisputeCases::class);
        $release = $service->requestRelease($org, $actor, $case->id, $reviewer->id, (string) Str::uuid(), 'evidence_reconciled');
        app(OrderRefundReservations::class)->submit($org, $actor, $case->id, $receipt->id, '100', '600', $reviewer->id, (string) Str::uuid());
        $base = "/work/{$org->slug}/finance/order-disputes";
        $url = $base."/{$case->id}/release";
        $this->actingAs($actor->user)->get($base.'?open='.$case->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selected.release.available', false)->where('selected.release.canRequest', false)->where('selected.release.latest.status', 'pending'));
        $this->getJson($url.'/options')->assertUnprocessable();
        $this->postJson($url, ['request_id' => (string) Str::uuid(), 'reviewer_id' => $reviewer->id, 'reason' => 'evidence_reconciled'])->assertUnprocessable();
        $reviewUrl = $base."/releases/{$release->id}";
        $handle = $this->actingAs($reviewer->user)->getJson($reviewUrl.'/review')->assertOk()->assertJsonPath('canApprove', false)->json('reviewHandle');
        $this->postJson($reviewUrl.'/decision', ['review' => $handle, 'outcome' => 'approved'])->assertUnprocessable();
        $this->postJson($reviewUrl.'/decision', ['review' => $handle, 'outcome' => 'rejected'])->assertOk()->assertJsonPath('outcome', 'rejected');
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(1)
            ->and(DB::table('order_dispute_release_decisions')->where('outcome', 'approved')->count())->toBe(0);
    }

    public function test_refund_review_is_opaque_independent_and_never_returns_money(): void
    {
        $this->withoutVite();
        [$org, $actor, $reviewer, $order, $invoice, $case, $receipt] = $this->refundFixture('refund-ui-workflow');
        $base = "/work/{$org->slug}/finance/order-disputes";
        $request = $base."/{$case->id}/refund";
        $this->actingAs($actor->user)->get($base.'?open='.$case->id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('selected.refund.canRequest', true)->has('selected.refund.history', 0));
        $options = $this->getJson($request.'/options')->assertOk()->assertJsonMissingPath('sources.0.receiptId')->assertJsonPath('sources.0.amount', '600.0000')->json();
        $quote = $this->postJson($request.'/quote', ['source' => $options['sources'][0]['key']])->assertOk()->assertJsonMissingPath('receiptId')->assertJsonPath('unreservedAmount', '600.0000')->json('quoteHandle');
        $data = ['quote' => $quote, 'amount' => '400', 'request_id' => (string) Str::uuid(), 'reviewer_id' => $reviewer->id];
        $this->postJson($request, [...$data, 'receipt_id' => $receipt->id])->assertUnprocessable();
        $this->postJson($request, [...$data, 'amount' => '601'])->assertUnprocessable();
        $payments = DB::table('payments')->count();
        $reservation = $this->postJson($request, $data)->assertCreated()->json('id');
        $this->postJson($request, $data)->assertCreated()->assertJsonPath('id', $reservation);
        $this->get($base.'?open='.$case->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selected.refund.history.0.status', 'pending')->where('selected.refund.history.0.canReview', false)
            ->missing('selected.refund.history.0.receiptId')->missing('selected.refund.history.0.binding'));
        $reviewUrl = $base."/refunds/{$reservation}";
        $this->getJson($reviewUrl.'/review')->assertNotFound();
        $this->actingAs($reviewer->user);
        $review = $this->getJson($reviewUrl.'/review')->assertOk()->assertJsonMissingPath('binding')->assertJsonMissingPath('receiptId')->assertJsonPath('canApprove', true)->json('reviewHandle');
        $this->postJson($reviewUrl.'/decision', ['review' => $review, 'outcome' => 'refunded'])->assertUnprocessable();
        $this->postJson($reviewUrl.'/decision', ['review' => $review, 'outcome' => 'approved'])->assertOk()->assertJsonPath('outcome', 'approved');
        expect(DB::table('payments')->count())->toBe($payments);
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(1);
        expect(app(OrderRefundReservations::class)->quote($org, $actor, $case->id, $receipt->id)['unreservedAmount'])->toBe('200.0000');
    }

    public function test_disabled_gate_keeps_protected_decline_available(): void
    {
        $this->withoutVite();
        [$org, $actor, $reviewer, $order, $invoice, $case, $receipt] = $this->refundFixture('refund-ui-disabled');
        $base = "/work/{$org->slug}/finance/order-disputes";
        $request = $base."/{$case->id}/refund";
        $this->actingAs($actor->user);
        $source = $this->getJson($request.'/options')->assertOk()->json('sources.0.key');
        $quote = $this->postJson($request.'/quote', ['source' => $source])->assertOk()->json('quoteHandle');
        $service = app(OrderRefundReservations::class);
        $reservation = $service->submit($org, $actor, $case->id, $receipt->id, '500', '600', $reviewer->id, (string) Str::uuid());
        $this->postJson($request, ['quote' => $quote, 'amount' => '100', 'request_id' => (string) Str::uuid(), 'reviewer_id' => $reviewer->id])->assertUnprocessable();
        config(['finance-refund-review.enabled' => false]);
        $this->get($base.'?open='.$case->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.refund.enabled', false)->where('selected.refund.canRequest', false)->where('selected.refund.history.0.status', 'pending'));
        $this->actingAs($reviewer->user);
        $reviewUrl = $base."/refunds/{$reservation->id}";
        $review = $this->getJson($reviewUrl.'/review')->assertOk()->assertJsonPath('canApprove', false)->json('reviewHandle');
        $this->postJson($reviewUrl.'/decision', ['review' => $review, 'outcome' => 'approved'])->assertUnprocessable();
        $this->postJson($reviewUrl.'/decision', ['review' => $review, 'outcome' => 'declined'])->assertOk()->assertJsonPath('outcome', 'declined');
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(1);
    }
}
