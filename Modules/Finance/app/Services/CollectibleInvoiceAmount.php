<?php

namespace Modules\Finance\Services;

use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\Payment;

/** Read the collectible total without changing any historical invoice lines. */
final class CollectibleInvoiceAmount
{
    public function __construct(private readonly InvoiceBillingReadAmounts $amounts) {}

    public function gross(Invoice $invoice): string
    {
        // The reviewed issued snapshot is authoritative; do not recompute it from line values.
        if ($this->amounts->markedInvoiceIds($invoice->organization_id)->where('invoice_id', $invoice->id)->exists()) {
            $payments = Payment::query()->where('organization_id', $invoice->organization_id)->whereIn('id', $invoice->allocations->pluck('payment_id'))->get()->keyBy('id');
            $evidence = $this->amounts->forBillingList($invoice->organization_id, collect([$invoice]), $payments)[$invoice->id] ?? null;
            if ($evidence === null || $evidence['source'] !== 'issued_frozen') {
                throw ValidationException::withMessages(['amount' => __('The issued invoice amount cannot be verified.')]);
            }

            return $evidence['gross'];
        }
        // Preserve legacy four-decimal allocation rounding, but do the whole computation exactly.
        $gross = '0';
        foreach ($invoice->lines as $line) {
            if (! is_numeric($line->quantity) || ! is_numeric($line->unit_price) || ! is_numeric($line->tax_rate)
                || ! preg_match('/^[0-9]+(?:\.[0-9]+)?$/D', $line->quantity)
                || ! preg_match('/^[0-9]+(?:\.[0-9]+)?$/D', $line->unit_price)
                || ! preg_match('/^[0-9]+(?:\.[0-9]+)?$/D', $line->tax_rate)) {
                throw ValidationException::withMessages(['amount' => __('The issued invoice amount cannot be verified.')]);
            }
            $base = bcmul($line->quantity, $line->unit_price, 10);
            $tax = bcdiv(bcmul($base, $line->tax_rate, 14), '100', 16);
            $gross = bcadd($gross, bcadd($base, $tax, 16), 16);
        }

        return SettlementAmount::positive(bcadd($gross, '0.00005', 4));
    }
}
