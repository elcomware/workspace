<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\Allocation;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\Payment;

final class AllocatePayment
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * Prevents mixed currencies, mismatched payer accounts, and over-allocation.
     */
    public function handle(Organization $organization, Membership $actor, Payment $payment, Invoice $invoice, string|float|int $amount): Allocation
    {
        $allocAmount = round((float) $amount, 4);
        if ($allocAmount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Allocation amount must be positive.']);
        }

        return DB::transaction(function () use ($organization, $actor, $payment, $invoice, $allocAmount): Allocation {
            $lockedPayment = Payment::query()->where('organization_id', $organization->id)->whereKey($payment->id)->with('allocations')->lockForUpdate()->firstOrFail();
            $lockedInvoice = Invoice::query()->where('organization_id', $organization->id)->whereKey($invoice->id)->with(['lines', 'allocations'])->lockForUpdate()->firstOrFail();

            if ($lockedPayment->account_id !== $lockedInvoice->account_id) {
                throw ValidationException::withMessages(['invoice_id' => 'Payment and invoice must belong to the same account.']);
            }
            if ($lockedPayment->currency !== $lockedInvoice->currency) {
                throw ValidationException::withMessages(['invoice_id' => 'Payment and invoice currencies must match.']);
            }

            $paymentUsed = (float) $lockedPayment->allocations->sum(fn (Allocation $a): float => (float) $a->amount);
            $paymentRemaining = round((float) $lockedPayment->amount - $paymentUsed, 4);
            if ($allocAmount > $paymentRemaining + 0.0001) {
                throw ValidationException::withMessages(['amount' => 'Allocation exceeds the unallocated payment balance.']);
            }

            $invoiceTotal = 0.0;
            foreach ($lockedInvoice->lines as $l) {
                $net = (float) $l->quantity * (float) $l->unit_price;
                $invoiceTotal += $net * (1.0 + (float) $l->tax_rate / 100.0);
            }
            $invoicePaid = (float) $lockedInvoice->allocations->sum(fn (Allocation $a): float => (float) $a->amount);
            $invoiceRemaining = round($invoiceTotal - $invoicePaid, 4);
            if ($allocAmount > $invoiceRemaining + 0.0001) {
                throw ValidationException::withMessages(['amount' => 'Allocation exceeds the remaining invoice balance.']);
            }

            $allocation = Allocation::create([
                'organization_id' => $organization->id,
                'payment_id' => $lockedPayment->id,
                'invoice_id' => $lockedInvoice->id,
                'amount' => number_format($allocAmount, 4, '.', ''),
            ]);

            $newRemaining = round($invoiceRemaining - $allocAmount, 4);
            $lockedInvoice->forceFill(['status' => $newRemaining <= 0.0001 ? 'paid' : 'partially_paid'])->save();

            $this->audit->record($organization, $actor, 'finance.payment.allocated', 'allocation', $allocation->id, [
                'payment_id' => $lockedPayment->id,
                'invoice_id' => $lockedInvoice->id,
                'amount' => $allocation->amount,
            ]);

            return $allocation;
        });
    }
}
