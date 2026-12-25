<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Commerce\BuyerOrderAccess;
use App\Contracts\Finance\BuyerPaymentReceipt;
use App\Contracts\Finance\BuyerPaymentReceiptSnapshot;
use App\Contracts\Finance\OrderSettlementAuthority;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\Payment;
use Modules\Finance\Services\ProviderCaptureSettlementEvidence;

final readonly class FinanceBuyerPaymentReceipt implements BuyerPaymentReceipt
{
    public function __construct(private BuyerOrderAccess $buyers, private AcceptedOrders $orders, private OrderSettlementAuthority $settlements, private ProviderCaptureSettlementEvidence $provider, private LegalEntities $entities) {}

    public function read(Organization $organization, User $buyer, int $orderId): ?BuyerPaymentReceiptSnapshot
    {
        if (DB::getDriverName() !== 'pgsql' || Auth::guard('web')->id() !== $buyer->id) {
            return null;
        }

        return DB::transaction(function () use ($organization, $buyer, $orderId): ?BuyerPaymentReceiptSnapshot {
            $witness = $this->buyers->lockForCheckout($buyer, $organization->id, $orderId);
            $order = $witness === null ? null : $this->orders->find($organization->id, $orderId);
            if ($witness === null || $order === null || ! in_array($order->origin, ['digital', 'training'], true) || $witness->origin !== $order->origin
                || $witness->lineId !== $order->lineId || $witness->accountId !== $order->accountId || $witness->buyerUserId !== $buyer->id) {
                return null;
            }
            $settled = $this->settlements->lock($organization->id, $orderId);
            $invoice = $settled === null ? null : Invoice::query()->where('organization_id', $organization->id)->where('legal_entity_id', $order->sellerId)->whereKey($settled->invoiceId)->first();
            $seller = $invoice === null ? null : $this->entities->find($organization->id, $order->sellerId);
            $receipts = $invoice === null ? null : $this->provider->forInvoice($invoice, $orderId);
            if ($settled === null || $invoice === null || $seller === null || $settled->verifiedAmount !== $order->total || $receipts === null || count($receipts) !== 1 || $receipts[0]->amount !== $order->total) {
                return null;
            }
            $payment = Payment::query()->where('organization_id', $organization->id)->where('legal_entity_id', $order->sellerId)->whereKey($receipts[0]->paymentId)->first();
            if ($payment === null || $payment->account_id !== $order->accountId || $payment->currency !== $order->currency || $payment->amount !== $order->total) {
                return null;
            }

            return new BuyerPaymentReceiptSnapshot($payment->reference, $order->reference, $invoice->reference, $payment->paid_on->toDateString(), $seller->name, $seller->address, $buyer->name, $order->titleEn, $order->titleFr, $order->currency, $order->minorUnits, $payment->amount);
        });
    }
}
