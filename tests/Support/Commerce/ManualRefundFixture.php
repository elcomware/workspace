<?php

namespace Tests\Support\Commerce;

use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\CreateReviewedOrderInvoice;
use Modules\Finance\Actions\PostReviewedOrderReceivable;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Models\OrderDisputeCase;
use Modules\Finance\Models\VerifiedReceipt;
use Modules\Finance\Services\OrderDisputeCases;
use Modules\Finance\Services\OrderReceiptReviews;
use Modules\Finance\Services\OrderReceivablePolicies;

/** Synthetic actual accepted invoice, posted receivable, verified partial bank receipt and continued case. */
trait ManualRefundFixture
{
    use OrderBillingFixture;

    /** @return array{Organization,Membership,Membership,AcceptedOrderSnapshot,Invoice,OrderDisputeCase,VerifiedReceipt} */
    private function refundFixture(string $slug, bool $continueHold = true): array
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact manual refund reservation requires PostgreSQL.');
        }
        [$org, $actor, $order, $reviewer] = $this->acceptedOrderFixture($slug);
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        config(['finance-estimates.reviewed_order_invoice_issuance' => true, 'finance-receivable.enabled' => true, 'finance-refund-review.enabled' => true]);
        $invoice = app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, '2026-06-20');
        app(ApplyChartOfAccounts::class)->handle($org, $order->sellerId);
        $accounts = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->whereIn('role', ['receivable', 'sales', 'vat_collected'])->pluck('id', 'role');
        $policy = app(OrderReceivablePolicies::class)->submitForOrder($org, $actor, $order->orderId, $activation, $accounts['receivable'], $accounts['sales'], $accounts['vat_collected'], $reviewer->id, null);
        app(OrderReceivablePolicies::class)->decide($org, $reviewer, $order->sellerId, $policy->id, $policy->binding, 'approved');
        app(PostReviewedOrderReceivable::class)->handle($org, $actor, $order->orderId, $policy->id);
        [$bank, $transaction] = $this->matchedReceiptFixture($org, $actor, $order, '600.0000', 'SYNTHETIC-REFUND-SOURCE');
        $review = app(OrderReceiptReviews::class)->submit($org, $actor, $order->orderId, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payer', 'SYNTHETIC-ORIGINAL-REFUND-SOURCE');
        app(OrderReceiptReviews::class)->decide($org, $reviewer, $review->id, $review->binding, 'approved');
        $receipt = VerifiedReceipt::query()->where('organization_id', $org->id)->where('bank_transaction_id', $transaction->id)->sole();
        $disputes = app(OrderDisputeCases::class);
        $case = $disputes->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'contested_payment');
        if ($continueHold) {
            $disputes->decide($org, $reviewer, $case->id, $case->binding, 'continue_hold');
        }

        return [$org, $actor, $reviewer, $order, $invoice->refresh(), $case, $receipt];
    }
}
