<?php

namespace Modules\Finance\Services;

use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Finance\OrderBillingSnapshot;
use App\Contracts\Finance\ProviderClearingPolicies;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\OrderInvoiceBinding;

/** Exact posted receivable and current reviewed clearing are required before a new dispatch claim. */
final class CheckoutFinancePreflight
{
    public function __construct(private readonly OrderReceivableEvidence $receivables, private readonly ProviderClearingPolicies $clearing) {}

    /**
     * Caller already holds organization, binding, active seller and invoice locks via OrderBilling::lock.
     * No remote calls. Current approval is checked independently of the posted invoice's historical policy.
     *
     * @return array{receivable_entry_id:int,receivable_line_id:int,clearing_policy_id:int,clearing_policy_version:int,clearing_approval_id:int,checked_at:string}|null
     */
    public function resolve(AcceptedOrderSnapshot $order, OrderBillingSnapshot $billing, CheckoutContext $context): ?array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Checkout Finance preflight requires an open transaction.');
        }
        if (DB::getDriverName() !== 'pgsql' || config('finance-receivable.enabled') !== true || config('finance-provider-capture.enabled') !== true
            || $billing->state !== 'collectible' || $billing->organizationId !== $order->organizationId || $billing->orderId !== $order->orderId
            || $billing->sellerId !== $order->sellerId || $billing->accountId !== $order->accountId || $billing->currency !== $order->currency
            || $billing->total !== $order->total || $billing->minorUnits !== $order->minorUnits) {
            return null;
        }
        $link = OrderInvoiceBinding::query()->where('organization_id', $order->organizationId)->where('order_id', $order->orderId)
            ->where('order_line_id', $order->lineId)->where('invoice_id', $billing->invoiceId)->first();
        $invoice = Invoice::query()->ofEntity($order->organizationId, $order->sellerId)->whereKey($billing->invoiceId)->first();
        $entry = $link !== null && $invoice !== null ? $this->receivables->verified($order, $invoice, $link) : null;
        if ($entry === null) {
            return null;
        }
        $at = now()->utc()->format('Y-m-d\TH:i:sP');
        $policy = $this->clearing->lock($order->organizationId, $order->sellerId, $order->currency, $context, $at);
        if ($policy === null || $policy->organizationId !== $order->organizationId || $policy->sellerId !== $order->sellerId || $policy->currency !== $order->currency
            || $policy->context != $context || $policy->id < 1 || $policy->version < 1 || $policy->approvalId < 1
            || $policy->receivableAccountId < 1 || $policy->clearingAccountId < 1 || $policy->receivableAccountId === $policy->clearingAccountId) {
            return null;
        }
        // Same seller/currency is not enough: the reviewed clearing must settle the actual receivable account charged by the journal.
        $lines = $entry->lines()->where('organization_id', $order->organizationId)->where('ledger_account_id', $policy->receivableAccountId)->limit(2)->get();
        $line = $lines->first();
        if ($lines->count() !== 1 || $line === null || $line->debit !== $order->total || $line->credit !== '0.0000') {
            return null;
        }

        return ['receivable_entry_id' => $entry->id, 'receivable_line_id' => $line->id, 'clearing_policy_id' => $policy->id,
            'clearing_policy_version' => $policy->version, 'clearing_approval_id' => $policy->approvalId, 'checked_at' => $at];
    }
}
