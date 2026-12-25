<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\Allocation;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\Payment;
use Modules\Finance\Services\CollectibleInvoiceAmount;
use Modules\Finance\Services\Money;
use Modules\Finance\Services\OrderReceiptAuthority;
use Modules\Finance\Services\SettlementAmount;

final class AllocatePayment
{
    public function __construct(private readonly AuditTrail $audit, private readonly CollectibleInvoiceAmount $amounts, private readonly OrderReceiptAuthority $orderReceipts) {}

    /**
     * Prevents mixed currencies, mismatched payer accounts, and over-allocation.
     */
    public function handle(Organization $organization, Membership $actor, Payment $payment, Invoice $invoice, string|float|int $amount, ?int $orderReviewId = null): Allocation
    {
        if ($actor->organization_id !== $organization->id) {
            throw ValidationException::withMessages(['invoice_id' => __('Payment and invoice must belong to the same organisation.')]);
        }
        $allocAmount = SettlementAmount::positive($amount);

        return DB::transaction(function () use ($organization, $actor, $payment, $invoice, $allocAmount, $orderReviewId): Allocation {
            // Order review allocation shares the checkout claim's organization lock.
            // Keep the established legacy/unbound path and acquire this before payment/invoice locks.
            if ($orderReviewId !== null) {
                Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            }
            $lockedPayment = Payment::query()->where('organization_id', $organization->id)->whereKey($payment->id)->with('allocations')->lockForUpdate()->firstOrFail();
            $lockedInvoice = Invoice::query()->where('organization_id', $organization->id)->whereKey($invoice->id)->with(['lines', 'allocations'])->lockForUpdate()->firstOrFail();

            if ($lockedPayment->provider_capture_posting_id !== null || ! $this->orderReceipts->allowsAllocation($lockedInvoice, $lockedPayment, $orderReviewId, $allocAmount)) {
                throw ValidationException::withMessages(['amount' => __('The receipt needs independent evidence matching this order and buyer.')]);
            }

            if ($lockedPayment->account_id !== $lockedInvoice->account_id) {
                throw ValidationException::withMessages(['invoice_id' => 'Payment and invoice must belong to the same account.']);
            }
            if ($lockedPayment->currency !== $lockedInvoice->currency) {
                throw ValidationException::withMessages(['invoice_id' => 'Payment and invoice currencies must match.']);
            }

            if (! in_array($lockedInvoice->status, ['issued', 'partially_paid'], true)) {
                throw ValidationException::withMessages(['amount' => __('The balance has changed. Review this invoice again.')]);
            }
            $entry = $lockedPayment->entry_id === null ? null : JournalEntry::query()->where('organization_id', $organization->id)->whereKey($lockedPayment->entry_id)->first();
            if (($lockedPayment->legal_entity_id !== null && $lockedPayment->legal_entity_id !== $lockedInvoice->legal_entity_id)
                || ($lockedPayment->entry_id !== null && ($entry === null || $entry->legal_entity_id !== $lockedInvoice->legal_entity_id))
                || Invoice::query()->where('organization_id', $organization->id)->whereIn('id', $lockedPayment->allocations->pluck('invoice_id'))->where('legal_entity_id', '<>', $lockedInvoice->legal_entity_id)->exists()) {
                throw ValidationException::withMessages(['invoice_id' => __('Payment and invoice must belong to the same legal entity.')]);
            }
            if ($lockedPayment->allocations->contains(fn (Allocation $a): bool => $a->invoice_id === $lockedInvoice->id)) {
                throw ValidationException::withMessages(['amount' => __('This payment is already allocated to the invoice.')]);
            }
            $paymentUsed = '0.0000';
            foreach ($lockedPayment->allocations as $used) {
                $paymentUsed = Money::add($paymentUsed, $used->amount);
            }
            $paymentRemaining = Money::sub($lockedPayment->amount, $paymentUsed);
            if (Money::cmp($allocAmount, $paymentRemaining) > 0) {
                throw ValidationException::withMessages(['amount' => 'Allocation exceeds the unallocated payment balance.']);
            }

            $invoicePaid = '0.0000';
            foreach ($lockedInvoice->allocations as $used) {
                $invoicePaid = Money::add($invoicePaid, $used->amount);
            }
            $invoiceRemaining = Money::sub($this->amounts->gross($lockedInvoice), $invoicePaid);
            if (Money::cmp($allocAmount, $invoiceRemaining) > 0) {
                throw ValidationException::withMessages(['amount' => 'Allocation exceeds the remaining invoice balance.']);
            }

            $allocation = Allocation::create([
                'organization_id' => $organization->id,
                'payment_id' => $lockedPayment->id,
                'invoice_id' => $lockedInvoice->id,
                'amount' => $allocAmount,
            ]);

            $newRemaining = Money::sub($invoiceRemaining, $allocAmount);
            $lockedInvoice->forceFill(['status' => Money::isZero($newRemaining) ? 'paid' : 'partially_paid'])->save();

            $this->audit->record($organization, $actor, 'finance.payment.allocated', 'allocation', $allocation->id, [
                'payment_id' => $lockedPayment->id,
                'invoice_id' => $lockedInvoice->id,
                'amount' => $allocation->amount,
            ]);

            return $allocation;
        });
    }
}
