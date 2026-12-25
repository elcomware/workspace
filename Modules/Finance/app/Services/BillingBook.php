<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\MemberDirectory;
use App\Contracts\Payroll\PayrollLedger;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\Allocation;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\JournalLine;
use Modules\Finance\Models\Payment;

/**
 * @phpstan-import-type ExactAmountRow from InvoiceBillingReadAmounts
 * @phpstan-import-type UnavailableRow from InvoiceBillingReadAmounts
 *
 * Billing documents and ledger postings in the shape the finance desk shows:
 * invoices with their receipts, and one posting row per economic event
 * (invoice, receipt, payroll accrual, manual journal entry).
 */
final class BillingBook
{
    public function __construct(
        private readonly MemberDirectory $members,
        private readonly PayrollLedger $payroll,
        private readonly InvoiceBillingReadAmounts $readAmounts,
    ) {}

    /** Total of an invoice's lines, tax included. */
    public static function total(Invoice $invoice): float
    {
        $total = 0.0;
        foreach ($invoice->lines as $line) {
            $total += (float) $line->quantity * (float) $line->unit_price * (1.0 + (float) $line->tax_rate / 100.0);
        }

        return round($total, 2);
    }

    /** The tax part of an invoice's total. */
    public static function tax(Invoice $invoice): float
    {
        $tax = 0.0;
        foreach ($invoice->lines as $line) {
            $tax += (float) $line->quantity * (float) $line->unit_price * (float) $line->tax_rate / 100.0;
        }

        return round($tax, 2);
    }

    /** Prototype status: Draft, Issued (incl. partially paid) or Paid. */
    public static function status(Invoice $invoice): string
    {
        return match ($invoice->status) {
            'draft' => 'Draft',
            'paid' => 'Paid',
            'void', 'cancelled' => 'Void',
            default => 'Issued',
        };
    }

    /**
     * @return list<array{id: string, reference: string, title: string, projectId: string, accountId: int, amount: float, tax: float, received: float, due: string, issuedOn: string|null, status: string, billingAmounts?: ExactAmountRow|UnavailableRow, payments: list<array{id: string, amount: float, date: string, reference: string, author: string, readAmount?:array{state:'exact',amount:string,currency:string}|array{state:'unavailable'}}>}>
     */
    public function invoices(int $organizationId, int $entityId, bool $canReadFrozen = false): array
    {
        $names = $this->members->displayNames($organizationId);
        $invoices = Invoice::query()->ofEntity($organizationId, $entityId)->with(['lines', 'allocations'])->orderByDesc('due_on')->orderByDesc('id')->get();
        $paymentIds = $invoices->flatMap(fn (Invoice $i) => $i->allocations->pluck('payment_id'))->unique()->values()->all();
        $payments = Payment::query()->where('organization_id', $organizationId)->whereIn('id', $paymentIds)->get()->keyBy('id');
        $displayAmounts = $this->readAmounts->forBillingList($organizationId, $invoices, $payments, $canReadFrozen);

        // For accepted orders, the immutable issued tax snapshot is the document's
        // amount. The legacy line rate is intentionally zero; never recompute it.
        $orderAmounts = DB::table('order_invoice_bindings as b')
            ->join('issued_invoice_tax_snapshots as f', fn ($j) => $j->on('f.organization_id', '=', 'b.organization_id')->on('f.invoice_id', '=', 'b.invoice_id'))
            ->where('b.organization_id', $organizationId)->where('f.legal_entity_id', $entityId)
            ->get(['f.invoice_id', 'f.net', 'f.tax', 'f.gross'])->keyBy('invoice_id');
        $rows = [];
        foreach ($invoices as $invoice) {
            $receipts = [];
            foreach ($invoice->allocations as $allocation) {
                /** @var Allocation $allocation */
                $payment = $payments->get($allocation->payment_id);
                if (! $payment instanceof Payment) {
                    continue;
                }
                $receipt = [
                    'id' => (string) $allocation->id,
                    'amount' => round((float) $allocation->amount, 2),
                    'date' => $payment->paid_on->toDateString(),
                    'reference' => $payment->reference,
                    'author' => $payment->provider_capture_posting_id !== null ? 'Provider' : ($payment->recorded_by !== null ? ($names[$payment->recorded_by] ?? 'Finance') : 'Imported'),
                ];
                $evidence = $displayAmounts[$invoice->id] ?? null;
                if (($evidence['source'] ?? null) === 'issued_frozen') {
                    $receipt['readAmount'] = ['state' => 'exact', 'amount' => $allocation->amount, 'currency' => $invoice->currency];
                } elseif (($evidence['source'] ?? null) === 'unavailable') {
                    $receipt['readAmount'] = ['state' => 'unavailable'];
                }
                $receipts[] = $receipt;
            }
            $first = $invoice->lines->first();
            $rows[] = [
                'id' => (string) $invoice->id,
                'reference' => $invoice->reference,
                'title' => $first !== null ? $first->description : $invoice->reference,
                'projectId' => $invoice->project_id !== null ? (string) $invoice->project_id : '',
                'accountId' => $invoice->account_id,
                'amount' => $orderAmounts->has($invoice->id) ? (float) $orderAmounts[$invoice->id]->gross : self::total($invoice),
                'tax' => $orderAmounts->has($invoice->id) ? (float) $orderAmounts[$invoice->id]->tax : self::tax($invoice),
                'received' => round(array_sum(array_column($receipts, 'amount')), 2),
                'due' => $invoice->due_on->toDateString(),
                'issuedOn' => $invoice->status === 'draft' ? null : $invoice->issued_on->toDateString(),
                'status' => self::status($invoice),
                'payments' => $receipts,
            ] + (isset($displayAmounts[$invoice->id]) ? ['billingAmounts' => $displayAmounts[$invoice->id]] : []);
        }

        return $rows;
    }

    /**
     * Ledger postings sorted by date (oldest first). Journal entries that back an
     * invoice or a payment are represented by the document itself, never twice.
     *
     * @param  list<array{id: string, reference: string, title: string, projectId: string, accountId: int, amount: float, tax: float, received: float, due: string, issuedOn: string|null, status: string, payments: list<array{id: string, amount: float, date: string, reference: string, author: string}>}>  $invoices
     * @return list<array{id: string, date: string, kind: string, reference: string, memo: string, project: string, by: string, debit: string, credit: string, amount: float, flow: string, estimated: bool, invoiceId: string, entryId: int|null, reverses: int|null, reversed: bool}>
     */
    public function postings(int $organizationId, int $entityId, bool $primary, array $invoices): array
    {
        /** @var list<array{id: string, date: string, kind: string, reference: string, memo: string, project: string, by: string, debit: string, credit: string, amount: float, flow: string, estimated: bool, invoiceId: string, entryId: int|null, reverses: int|null, reversed: bool}> $rows */
        $rows = [];
        /** @param  array{id: string, date: string, kind: string, reference: string, memo: string, project: string, by: string, debit: string, credit: string, amount: float, flow: string, estimated: bool, invoiceId: string, entryId?: int|null, reverses?: int|null, reversed?: bool}  $row */
        $post = static function (array $row) use (&$rows): void {
            if ($row['amount'] > 0) {
                $rows[] = [
                    'id' => $row['id'],
                    'date' => $row['date'],
                    'kind' => $row['kind'],
                    'reference' => $row['reference'],
                    'memo' => $row['memo'],
                    'project' => $row['project'],
                    'by' => $row['by'],
                    'debit' => $row['debit'],
                    'credit' => $row['credit'],
                    'amount' => $row['amount'],
                    'flow' => $row['flow'],
                    'estimated' => $row['estimated'],
                    'invoiceId' => $row['invoiceId'],
                    'entryId' => $row['entryId'] ?? null,
                    'reverses' => $row['reverses'] ?? null,
                    'reversed' => $row['reversed'] ?? false,
                ];
            }
        };

        $orderJournal = DB::table('order_invoice_bindings as b')
            ->join('issued_invoice_tax_snapshots as f', fn ($j) => $j->on('f.organization_id', '=', 'b.organization_id')->on('f.invoice_id', '=', 'b.invoice_id'))
            ->join('invoices as i', fn ($j) => $j->on('i.organization_id', '=', 'b.organization_id')->on('i.id', '=', 'b.invoice_id'))
            ->leftJoin('order_receivable_postings as p', fn ($j) => $j->on('p.organization_id', '=', 'b.organization_id')->on('p.invoice_id', '=', 'b.invoice_id')->on('p.journal_entry_id', '=', 'i.entry_id'))
            ->where('b.organization_id', $organizationId)->where('i.legal_entity_id', $entityId)
            ->get(['b.invoice_id', 'p.journal_entry_id', 'f.net', 'f.tax'])->keyBy('invoice_id');
        // Provider captures are actual posted journal entries (provider clearing, not cash).
        // Skip only their virtual receipt row and include their actual journal once below.
        $captureAllocations = DB::table('allocations as a')
            ->join('payments as p', fn ($j) => $j->on('p.organization_id', '=', 'a.organization_id')->on('p.id', '=', 'a.payment_id'))
            ->join('provider_capture_postings as c', fn ($j) => $j->on('c.organization_id', '=', 'p.organization_id')->on('c.id', '=', 'p.provider_capture_posting_id')->on('c.invoice_id', '=', 'a.invoice_id'))
            ->where('a.organization_id', $organizationId)->where('p.legal_entity_id', $entityId)->pluck('a.id')->map(fn ($id) => (string) $id)->flip();
        foreach ($invoices as $i) {
            if ($i['status'] === 'Draft' || $i['status'] === 'Void') {
                continue;
            }
            $date = $i['issuedOn'] ?? $i['due'];
            $journal = $orderJournal->get((int) $i['id']);
            $post(['id' => 'invoice-'.$i['id'], 'date' => $date, 'kind' => 'Invoice', 'reference' => $i['reference'], 'memo' => $i['title'], 'project' => $i['projectId'], 'by' => 'Billing', 'debit' => 'receivable', 'credit' => 'sales', 'amount' => $journal !== null ? (float) $journal->net : round($i['amount'] - $i['tax'], 2), 'flow' => '', 'estimated' => false, 'invoiceId' => $i['id'], 'entryId' => $journal?->journal_entry_id !== null ? (int) $journal->journal_entry_id : null]);
            // Tax on the invoice is owed to the state, not earned by the company.
            $post(['id' => 'invoice-tax-'.$i['id'], 'date' => $date, 'kind' => 'Invoice tax', 'reference' => $i['reference'], 'memo' => $i['title'], 'project' => $i['projectId'], 'by' => 'Billing', 'debit' => 'receivable', 'credit' => 'vat_collected', 'amount' => $journal !== null ? (float) $journal->tax : $i['tax'], 'flow' => '', 'estimated' => false, 'invoiceId' => $i['id'], 'entryId' => $journal?->journal_entry_id !== null ? (int) $journal->journal_entry_id : null]);
            foreach ($i['payments'] as $p) {
                if ($captureAllocations->has($p['id'])) {
                    continue;
                }
                $post(['id' => 'receipt-'.$i['id'].'-'.$p['id'], 'date' => $p['date'], 'kind' => $p['author'] === 'Imported' ? 'Imported receipt' : 'Receipt', 'reference' => $p['reference'], 'memo' => $i['title'], 'project' => $i['projectId'], 'by' => $p['author'], 'debit' => 'cash', 'credit' => 'receivable', 'amount' => $p['amount'], 'flow' => 'Operations', 'estimated' => false, 'invoiceId' => $i['id']]);
            }
        }

        foreach ($primary ? $this->payroll->postings($organizationId) : [] as $v) {
            $date = $v->approvedOn ?? $v->period.'-01';
            $memo = 'Payroll · '.$v->period;
            $post(['id' => 'accrue-'.$v->id, 'date' => $date, 'kind' => 'Payroll', 'reference' => $v->id, 'memo' => $memo, 'project' => '', 'by' => 'Payroll', 'debit' => 'payroll', 'credit' => 'wages', 'amount' => $v->net, 'flow' => '', 'estimated' => $v->approvedOn === null, 'invoiceId' => '']);
            $post(['id' => 'provision-'.$v->id, 'date' => $date, 'kind' => 'Provision', 'reference' => $v->id, 'memo' => $memo, 'project' => '', 'by' => 'Payroll', 'debit' => 'payroll', 'credit' => 'provisions', 'amount' => round($v->cost - $v->net, 2), 'flow' => '', 'estimated' => $v->approvedOn === null, 'invoiceId' => '']);
            if ($v->paidOn !== null) {
                $post(['id' => 'salary-'.$v->id, 'date' => $v->paidOn, 'kind' => 'Salary paid', 'reference' => $v->reference ?? $v->id, 'memo' => $memo, 'project' => '', 'by' => 'Payroll', 'debit' => 'wages', 'credit' => 'cash', 'amount' => $v->net, 'flow' => 'Operations', 'estimated' => false, 'invoiceId' => '']);
            }
        }

        $documentEntries = array_filter(array_merge(
            Invoice::query()->ofEntity($organizationId, $entityId)->whereNotNull('entry_id')->pluck('entry_id')->all(),
            Payment::query()->where('organization_id', $organizationId)->whereNotNull('entry_id')->whereNull('provider_capture_posting_id')->pluck('entry_id')->all(),
        ));
        $names = $this->members->displayNames($organizationId);
        $keys = LedgerChart::keysByAccount($organizationId, $entityId);
        $entries = JournalEntry::query()
            ->ofEntity($organizationId, $entityId)
            ->where('status', 'posted')
            ->whereNotIn('id', $documentEntries)
            ->with('lines.ledgerAccount')
            ->orderBy('transaction_date')->orderBy('id')
            ->get();
        $reversed = $entries->pluck('reversal_of_id')->filter()->all();
        foreach ($entries as $entry) {
            $debits = $entry->lines->filter(fn (JournalLine $l): bool => (float) $l->debit > 0)->values();
            $credits = $entry->lines->filter(fn (JournalLine $l): bool => (float) $l->credit > 0)->values();
            $type = $entry->kind !== null ? LedgerChart::journalType($entry->kind) : null;
            foreach ($debits as $n => $line) {
                $credit = $credits->get(min($n, max(0, $credits->count() - 1)));
                if (! $credit instanceof JournalLine) {
                    continue;
                }
                $debitKey = $keys[$line->ledger_account_id] ?? LedgerChart::keyFor($line->ledgerAccount->category);
                $creditKey = $keys[$credit->ledger_account_id] ?? LedgerChart::keyFor($credit->ledgerAccount->category);
                $flow = $type !== null ? $type[3] : (($debitKey === 'cash' || $creditKey === 'cash') ? 'Operations' : '');
                $label = $entry->kind ?? 'Journal entry';
                $post([
                    'id' => 'entry-'.$entry->id.'-'.$n,
                    'date' => $entry->transaction_date->toDateString(),
                    'kind' => $entry->reversal_of_id !== null ? 'Reverse · '.$label : $label,
                    'reference' => $entry->reference,
                    'memo' => $entry->description,
                    'project' => $line->project_id !== null ? (string) $line->project_id : ($credit->project_id !== null ? (string) $credit->project_id : ''),
                    'by' => $entry->provider_capture_posting_id !== null ? 'Provider' : ($entry->automatic_execution_id !== null ? __('System') : ($entry->posted_by !== null ? ($names[$entry->posted_by] ?? 'Finance') : 'Finance')),
                    'debit' => $debitKey,
                    'credit' => $creditKey,
                    'amount' => round((float) $line->debit, 2),
                    'flow' => $flow,
                    'estimated' => false,
                    'invoiceId' => '',
                    'entryId' => $entry->id,
                    'reverses' => $entry->reversal_of_id,
                    'reversed' => in_array($entry->id, $reversed, true),
                ]);
            }
        }

        usort($rows, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']));

        return $rows;
    }
}
