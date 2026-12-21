<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Finance\ClientInvoice;
use App\Contracts\Finance\ClientInvoices;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Services\BillingBook;

final class IssuedClientInvoices implements ClientInvoices
{
    /** @return list<ClientInvoice> */
    public function issued(int $organizationId, int $accountId, int $projectId): array
    {
        $result = [];
        $invoices = Invoice::query()->where('organization_id', $organizationId)
            ->where('account_id', $accountId)->where('project_id', $projectId)->whereIn('status', ['issued', 'paid', 'partial', 'partially_paid', 'overdue'])
            ->with(['lines', 'allocations.payment'])->orderByDesc('issued_on')->orderByDesc('id')->get();
        foreach ($invoices as $invoice) {
            $total = BillingBook::total($invoice);
            $balance = $invoice->status === 'paid' ? 0.0 : max(0.0, round($total - (float) $invoice->allocations->sum('amount'), 2));
            $lines = [];
            foreach ($invoice->lines as $line) {
                $lines[] = ['description' => $line->description, 'quantity' => $line->quantity, 'price' => $line->unit_price, 'taxRate' => $line->tax_rate];
            }
            $receipts = [];
            foreach ($invoice->allocations as $allocation) {
                $payment = $allocation->payment;
                if (! $payment || $payment->organization_id !== $organizationId || $payment->account_id !== $accountId || $payment->currency !== $invoice->currency) {
                    continue;
                }
                // A payment can cover other projects. Only disclose this invoice's share.
                $receipts[] = ['reference' => $payment->reference, 'paid' => $payment->paid_on->toDateString(), 'method' => $payment->method, 'amount' => (float) $allocation->amount];
            }
            $result[] = new ClientInvoice((string) $invoice->id, $invoice->reference, $invoice->issued_on->toDateString(), $invoice->due_on->toDateString(), $invoice->currency, $total, $balance, $balance <= 0 ? 'Paid' : ($invoice->due_on->lt(today()) ? 'Overdue' : ($balance < $total ? 'Part paid' : 'Issued')), $lines, $receipts);
        }

        return $result;
    }
}
