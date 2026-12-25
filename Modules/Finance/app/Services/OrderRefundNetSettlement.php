<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\OrderInvoiceBinding;

/** Finance read authority for manual fixed-service return history; caller must authorize the read. */
final class OrderRefundNetSettlement
{
    public function __construct(private readonly AcceptedOrders $orders, private readonly LegalEntities $entities, private readonly OrderReceivableEvidence $receivable, private readonly OrderReceiptAuthority $receipts, private readonly OrderRefundAdjustmentEvidence $adjustments, private readonly HostedCheckoutInFlight $checkout) {}

    public function find(int $organizationId, int $orderId): ?OrderRefundNetSettlementSnapshot
    {
        if (DB::getDriverName() !== 'pgsql') {
            return null;
        }

        return DB::transaction(function () use ($organizationId, $orderId): ?OrderRefundNetSettlementSnapshot {
            if (Organization::query()->whereKey($organizationId)->lockForUpdate()->first() === null) {
                return null;
            }
            $order = $this->orders->find($organizationId, $orderId);
            if ($order === null || $order->organizationId !== $organizationId || $order->orderId !== $orderId || $order->origin !== 'fixed_request' || $order->fulfilment !== 'service' || ! is_numeric($order->total) || $this->checkout->blocksManualAllocation($organizationId, $orderId)) {
                return null;
            }
            $seller = $this->entities->lock($organizationId, $order->sellerId);
            $link = OrderInvoiceBinding::query()->where('organization_id', $organizationId)->where('order_id', $orderId)->lockForUpdate()->first();
            if ($seller === null || $seller->currency !== $order->currency || $link === null || $link->order_line_id !== $order->lineId) {
                return null;
            }
            $invoice = Invoice::query()->ofEntity($organizationId, $order->sellerId)->whereKey($link->invoice_id)->lockForUpdate()->first();
            if ($invoice === null) {
                return null;
            }
            $entry = $this->receivable->verified($order, $invoice, $link);
            $receipts = $this->receipts->manualEvidence($invoice, $orderId);
            if ($entry === null || $receipts === null) {
                return null;
            }
            $debits = $entry->lines()->where('organization_id', $organizationId)->where('debit', $order->total)->where('credit', '0')->limit(2)->get();
            $line = $debits->first();
            if ($debits->count() !== 1 || $line === null) {
                return null;
            }
            $gross = '0.0000';
            foreach ($receipts as $receipt) {
                if ($receipt->receivableAccountId !== $line->ledger_account_id || bccomp($receipt->amount, bcadd($receipt->amount, '0', $order->minorUnits), 4) !== 0) {
                    return null;
                }
                $gross = bcadd($gross, $receipt->amount, 4);
            }
            $adjustments = $this->adjustments->forInvoice($invoice, $orderId, $receipts);
            if ($adjustments === null || bccomp($gross, $order->total, 4) > 0) {
                return null;
            }
            $returned = '0.0000';
            $sources = [];
            foreach ($receipts as $receipt) {
                $sources[$receipt->receiptId] = ['receiptId' => $receipt->receiptId, 'gross' => $receipt->amount, 'returned' => '0.0000', 'net' => $receipt->amount];
            }
            foreach ($adjustments as $return) {
                if (! is_numeric($return->amount) || ! isset($sources[$return->receipt_id])) {
                    return null;
                }
                $returned = bcadd($returned, $return->amount, 4);
                $sources[$return->receipt_id]['returned'] = bcadd($sources[$return->receipt_id]['returned'], $return->amount, 4);
                $sources[$return->receipt_id]['net'] = bcsub($sources[$return->receipt_id]['gross'], $sources[$return->receipt_id]['returned'], 4);
            }
            if (bccomp($returned, $gross, 4) > 0) {
                return null;
            }

            return new OrderRefundNetSettlementSnapshot($organizationId, $orderId, $invoice->id, $order->currency, $order->minorUnits, $order->total, $gross, $returned, bcsub($gross, $returned, 4), array_values($sources));
        });
    }
}
