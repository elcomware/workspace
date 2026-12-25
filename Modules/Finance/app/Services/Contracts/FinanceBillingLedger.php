<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Finance\BillingLedger;
use App\Contracts\Finance\BillingMovement;
use Illuminate\Support\Facades\DB;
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
        $orderAmounts = DB::table('order_invoice_bindings as b')->join('issued_invoice_tax_snapshots as f', fn ($j) => $j->on('f.organization_id', '=', 'b.organization_id')->on('f.invoice_id', '=', 'b.invoice_id'))
            ->where('b.organization_id', $organizationId)->pluck('f.gross', 'f.invoice_id');
        foreach ($invoices as $invoice) {
            $movements[] = new BillingMovement($invoice->issued_on->toDateString(), 'invoice', $invoice->project_id, $orderAmounts->has($invoice->id) ? (float) $orderAmounts[$invoice->id] : BillingBook::total($invoice));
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
