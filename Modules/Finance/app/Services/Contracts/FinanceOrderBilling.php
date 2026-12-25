<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Finance\OrderBillingSnapshot;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\OrderInvoiceBinding;
use Modules\Finance\Services\OrderInvoiceEvidence;
use Modules\Finance\Services\OrderReceiptAuthority;
use Modules\Finance\Services\OrderRefundAdjustmentEvidence;

final class FinanceOrderBilling implements OrderBilling
{
    public function __construct(
        private readonly AcceptedOrders $orders,
        private readonly LegalEntities $entities,
        private readonly OrderInvoiceEvidence $evidence,
        private readonly OrderReceiptAuthority $receipts,
        private readonly OrderRefundAdjustmentEvidence $refunds,
    ) {}

    public function find(int $organizationId, int $orderId): ?OrderBillingSnapshot
    {
        return $this->read($organizationId, $orderId, false);
    }

    public function lock(int $organizationId, int $orderId): ?OrderBillingSnapshot
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Order billing lock requires an open transaction.');
        }
        if (DB::getDriverName() !== 'pgsql' || Organization::query()->whereKey($organizationId)->lockForUpdate()->first() === null) {
            return null;
        }

        return $this->read($organizationId, $orderId, true);
    }

    /** Internal decision confirmation can inspect the one pending review it is deciding. */
    public function lockForReview(int $organizationId, int $orderId, int $reviewId): ?OrderBillingSnapshot
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Order billing lock requires an open transaction.');
        }
        if (DB::getDriverName() !== 'pgsql' || Organization::query()->whereKey($organizationId)->lockForUpdate()->first() === null) {
            return null;
        }

        return $this->read($organizationId, $orderId, true, $reviewId);
    }

    private function read(int $organizationId, int $orderId, bool $locked, ?int $allowedPending = null): ?OrderBillingSnapshot
    {
        if (DB::getDriverName() !== 'pgsql') {
            return null;
        }
        $query = OrderInvoiceBinding::query()->where('organization_id', $organizationId)->where('order_id', $orderId);
        $binding = ($locked ? $query->lockForUpdate() : $query)->first();
        if ($binding === null) {
            return null;
        }
        $order = $this->orders->find($organizationId, $orderId);
        if ($order === null || $binding->order_line_id !== $order->lineId) {
            return null;
        }
        $seller = $locked ? $this->entities->lock($organizationId, $order->sellerId) : $this->entities->find($organizationId, $order->sellerId);
        if ($seller === null || $seller->status !== 'active' || $seller->currency !== $order->currency) {
            return null;
        }
        $invoices = Invoice::query()->where('organization_id', $organizationId)->whereKey($binding->invoice_id);
        $invoice = ($locked ? $invoices->lockForUpdate() : $invoices)->first();
        if ($invoice === null) {
            return null;
        }
        if ($this->refunds->blocksCollectible($organizationId, $orderId, $invoice->id) || ! $this->evidence->matches($order, $invoice, $binding->binding)) {
            return null;
        }

        $received = $this->receipts->received($invoice, $orderId, $allowedPending);
        if ($received === null || ! is_numeric($order->total) || bccomp($received, $order->total, 4) > 0) {
            return null;
        }
        $remaining = bcsub($order->total, $received, 4);
        $settled = bccomp($remaining, '0', 4) === 0;
        if (($invoice->status === 'paid') !== $settled
            || ($invoice->status === 'partially_paid') !== (! $settled && bccomp($received, '0', 4) > 0)) {
            return null;
        }

        return new OrderBillingSnapshot($organizationId, $orderId, $invoice->id, $order->accountId, $order->sellerId,
            $order->currency, $order->minorUnits, $order->total, $received, $remaining, $settled ? 'settled' : 'collectible');
    }
}
