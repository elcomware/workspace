<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderSettlementAuthority;
use App\Contracts\Finance\VerifiedOrderSettlementSnapshot;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\OrderInvoiceBinding;
use Modules\Finance\Services\HostedCheckoutInFlight;
use Modules\Finance\Services\OrderReceiptAuthority;
use Modules\Finance\Services\OrderReceivableEvidence;
use Modules\Finance\Services\OrderRefundAdjustmentEvidence;
use Modules\Finance\Services\ProviderCaptureSettlementEvidence;
use Modules\Finance\Services\VerifiedManualReceiptEvidence;
use Modules\Finance\Services\VerifiedProviderReceiptEvidence;

/** Exact current manual and provider full-set evidence; verified returns block legacy full-set authority. */
final class FinanceOrderSettlementAuthority implements OrderSettlementAuthority
{
    public function __construct(
        private readonly AcceptedOrders $orders,
        private readonly LegalEntities $entities,
        private readonly OrderReceivableEvidence $receivable,
        private readonly OrderReceiptAuthority $receipts,
        private readonly OrderAccessHolds $holds,
        private readonly HostedCheckoutInFlight $checkout,
        private readonly ProviderCaptureSettlementEvidence $provider,
        private readonly OrderRefundAdjustmentEvidence $refunds,
    ) {}

    public function find(int $organizationId, int $orderId): ?VerifiedOrderSettlementSnapshot
    {
        if (DB::getDriverName() !== 'pgsql') {
            return null;
        }

        return DB::transaction(fn () => $this->lock($organizationId, $orderId));
    }

    public function lock(int $organizationId, int $orderId): ?VerifiedOrderSettlementSnapshot
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Order settlement lock requires an existing transaction.');
        }
        if (DB::getDriverName() !== 'pgsql' || $orderId < 1 || Organization::query()->whereKey($organizationId)->lockForUpdate()->first() === null) {
            return null;
        }
        $order = $this->orders->find($organizationId, $orderId);
        if ($order === null || $order->organizationId !== $organizationId || $order->orderId !== $orderId
            || ! is_numeric($order->total) || bccomp($order->total, '0', 4) <= 0 || $order->minorUnits < 0 || $order->minorUnits > 4) {
            return null;
        }
        $seller = $this->entities->lock($organizationId, $order->sellerId);
        if ($seller === null || $seller->status !== 'active' || $seller->currency !== $order->currency) {
            return null;
        }
        $binding = OrderInvoiceBinding::query()->where('organization_id', $organizationId)->where('order_id', $orderId)->lockForUpdate()->first();
        if ($binding === null || $binding->order_line_id !== $order->lineId) {
            return null;
        }
        $invoice = Invoice::query()->ofEntity($organizationId, $seller->id)->whereKey($binding->invoice_id)->lockForUpdate()->first();
        if ($invoice === null || $invoice->status !== 'paid') {
            // Status is only a consistency gate, never the evidence of payment.
            return null;
        }
        if ($this->refunds->blocksCollectible($organizationId, $orderId, $invoice->id)) {
            return null;
        }
        $entry = $this->receivable->verified($order, $invoice, $binding);
        if ($entry === null) {
            return null;
        }
        $debits = $entry->lines()->where('organization_id', $organizationId)->where('debit', $order->total)->where('credit', '0')->limit(2)->get();
        $debit = $debits->first();
        if ($debits->count() !== 1 || $debit === null) {
            return null;
        }
        $hold = $this->holds->lock($organizationId, $orderId);
        if ($hold === null || $hold->organizationId !== $organizationId || $hold->orderId !== $orderId || $hold->lineId !== $order->lineId || $hold->activeCount !== 0) {
            return null;
        }
        $evidence = $this->receipts->manualEvidence($invoice, $orderId);
        $provider = $this->provider->forInvoice($invoice, $orderId);
        if ($evidence === null || $provider === null || ($evidence === [] && $provider === [])
            || ($provider === [] && ($order->origin !== 'fixed_request' || $order->fulfilment !== 'service' || $this->checkout->blocksManualAllocation($organizationId, $orderId)))) {
            return null;
        }
        $evidence = array_merge($evidence, $provider);
        usort($evidence, fn ($a, $b): int => strcmp($a->verifiedAt, $b->verifiedAt));
        $received = '0.0000';
        foreach ($evidence as $source) {
            if ($source->receivableAccountId !== $debit->ledger_account_id || bccomp($source->amount, bcadd($source->amount, '0', $order->minorUnits), 4) !== 0) {
                return null;
            }
            $received = bcadd($received, $source->amount, 4);
        }
        $last = end($evidence);
        if ($received !== $order->total || $last === false) {
            return null;
        }
        $digest = hash('sha256', json_encode([$provider === [] ? 'order_manual_settlement_v1' : 'order_provider_settlement_v1', $organizationId, $orderId, $order->lineId, $order->accountId, $order->sellerId, $invoice->id, $binding->binding, $entry->id, $debit->id, $order->currency, $order->minorUnits, $order->total, array_map(fn (VerifiedManualReceiptEvidence|VerifiedProviderReceiptEvidence $source): string => $source->digest, $evidence)], JSON_THROW_ON_ERROR));

        return new VerifiedOrderSettlementSnapshot($organizationId, $orderId, $order->lineId, $order->accountId, $order->sellerId, $invoice->id, $order->currency, $order->minorUnits, $order->total, $received, $digest, count($evidence), $last->verifiedAt);
    }
}
