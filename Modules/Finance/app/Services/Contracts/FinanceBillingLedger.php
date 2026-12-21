<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Finance\BillingLedger;
use App\Contracts\Finance\BillingMovement;
use Modules\Finance\Models\Allocation;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\Payment;
use Modules\Finance\Services\BillingBook;

/** Finance's implementation of issued invoices and receipts as dated movements. */
final class FinanceBillingLedger implements BillingLedger
{
    public function movements(int $organizationId): array
    {
        $movements = [];
        $invoices = Invoice::query()->where('organization_id', $organizationId)->whereNotIn('status', ['draft', 'void', 'cancelled'])->with(['lines', 'allocations'])->get();
        $payments = Payment::query()->where('organization_id', $organizationId)->pluck('paid_on', 'id');
        foreach ($invoices as $invoice) {
            $movements[] = new BillingMovement($invoice->issued_on->toDateString(), 'invoice', $invoice->project_id, BillingBook::total($invoice));
            foreach ($invoice->allocations as $allocation) {
                /** @var Allocation $allocation */
                $paid = $payments->get($allocation->payment_id);
                if ($paid !== null) {
                    $movements[] = new BillingMovement(substr((string) $paid, 0, 10), 'receipt', $invoice->project_id, round((float) $allocation->amount, 2));
                }
            }
        }
        usort($movements, static fn (BillingMovement $a, BillingMovement $b): int => strcmp($a->date, $b->date));

        return $movements;
    }
}
