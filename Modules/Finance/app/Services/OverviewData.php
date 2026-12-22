<?php

namespace Modules\Finance\Services;

use Illuminate\Support\Facades\DB;

/** The overview of an entity's books: the four numbers, what needs attention, cash by month, latest entries. */
final class OverviewData
{
    public function __construct(
        private readonly LedgerReports $reports,
        private readonly FiscalCalendar $calendar,
        private readonly InvoiceBillingReadAmounts $billingAmounts,
    ) {}

    /** @return array<string, mixed> */
    public function forEntity(int $organizationId, int $entityId, string $today, int $fiscalStartMonth, ?string $expectedCurrency = null, bool $canReadFrozen = false): array
    {
        $yearStart = $this->calendar->reportStart($organizationId, $entityId, $today, $fiscalStartMonth);

        return [
            'headline' => $this->reports->headline($organizationId, $entityId, $today, $yearStart, $expectedCurrency),
            'yearStart' => $yearStart,
            'cashByMonth' => $this->reports->cashByMonth($organizationId, $entityId, $today, expectedCurrency: $expectedCurrency),
            'attention' => $this->attention($organizationId, $entityId, $today, $canReadFrozen, $expectedCurrency),
            'recent' => $this->recent($organizationId, $entityId),
        ];
    }

    /** @return list<array{kind: string, title: string, detail: string, count: int, amount: string|null, section: string, amountState?:'exact'|'unavailable'|'mixed_currency',currency?:string|null}> */
    public function attention(int $organizationId, int $entityId, string $today, bool $canReadFrozen = false, ?string $expectedCurrency = null): array
    {
        $items = [];

        $overdue = DB::table('invoices as i')->where('i.organization_id', $organizationId)->where('i.legal_entity_id', $entityId)
            ->whereIn('i.status', ['issued', 'partially_paid'])->whereDate('i.due_on', '<', $today)
            ->selectRaw('i.id, (SELECT COALESCE(SUM(il.quantity * il.unit_price * (1 + il.tax_rate / 100.0)), 0) FROM invoice_lines il WHERE il.invoice_id = i.id AND il.organization_id = i.organization_id) as total,'
                .' (SELECT COALESCE(SUM(a.amount), 0) FROM allocations a WHERE a.invoice_id = i.id AND a.organization_id = i.organization_id) as paid')
            ->get();
        if ($overdue->isNotEmpty()) {
            $ids = array_values($overdue->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());
            $evidence = $canReadFrozen ? $this->billingAmounts->forReviewedSelection($organizationId, $ids) : [];
            if ($evidence !== []) {
                $aggregate = $this->billingAmounts->balanceOf($ids, $evidence, $expectedCurrency);
                $owed = $aggregate['amount'];
                $metadata = ['amountState' => $aggregate['state'], 'currency' => $aggregate['currency']];
            } elseif (! $canReadFrozen && $this->billingAmounts->markedInvoiceIds($organizationId)->whereIntegerInRaw('invoice_id', $ids)->exists()) {
                $owed = null;
                $metadata = ['amountState' => 'unavailable', 'currency' => null];
            } else {
                $owed = '0.0000';
                foreach ($overdue as $row) {
                    $owed = Money::add($owed, Money::sub(Money::of($row->total), Money::of($row->paid)));
                }
                $metadata = [];
            }
            $items[] = ['kind' => 'overdue', 'title' => $overdue->count() === 1 ? '1 invoice is overdue' : $overdue->count().' invoices are overdue', 'detail' => 'Clients still owe this. Send a reminder or record the payment.', 'count' => $overdue->count(), 'amount' => $owed, 'section' => 'invoices'] + $metadata;
        }

        $unbalanced = DB::table('journal_entries as e')
            ->join('journal_lines as l', fn ($j) => $j->on('l.entry_id', '=', 'e.id')->on('l.organization_id', '=', 'e.organization_id'))
            ->where('e.organization_id', $organizationId)->where('e.legal_entity_id', $entityId)->where('e.status', 'draft')
            ->groupBy('e.id')->havingRaw('SUM(l.debit) <> SUM(l.credit)')->selectRaw('e.id')->get();
        if ($unbalanced->isNotEmpty()) {
            $items[] = ['kind' => 'drafts', 'title' => $unbalanced->count() === 1 ? '1 draft entry does not balance' : $unbalanced->count().' draft entries do not balance', 'detail' => 'Debits and credits must be equal before an entry can be posted.', 'count' => $unbalanced->count(), 'amount' => null, 'section' => 'journals'];
        }

        $toClose = DB::table('fiscal_periods as p')->where('p.organization_id', $organizationId)->where('p.legal_entity_id', $entityId)
            ->where('p.status', 'open')->whereDate('p.ends', '<', $today)
            ->whereExists(fn ($s) => $s->selectRaw('1')->from('journal_entries as e')->whereColumn('e.period_id', 'p.id')->whereColumn('e.organization_id', 'p.organization_id'))
            ->count();
        if ($toClose > 0) {
            $items[] = ['kind' => 'periods', 'title' => $toClose === 1 ? '1 finished month is still open' : $toClose.' finished months are still open', 'detail' => 'Close a month once its entries are checked, so nobody changes it by accident.', 'count' => $toClose, 'amount' => null, 'section' => 'periods'];
        }

        return $items;
    }

    /** @return array<int, array<string, mixed>> */
    private function recent(int $organizationId, int $entityId): array
    {
        return DB::table('journal_entries as e')
            ->where('e.organization_id', $organizationId)->where('e.legal_entity_id', $entityId)->where('e.status', 'posted')
            ->orderByDesc('e.transaction_date')->orderByDesc('e.id')->limit(6)
            ->selectRaw('e.id, e.reference, e.transaction_date as date, e.description, e.journal_code as journal, e.posted_by,'
                .' (SELECT COALESCE(SUM(l.debit), 0) FROM journal_lines l WHERE l.organization_id = e.organization_id AND l.entry_id = e.id) as amount')
            ->get()
            ->map(static fn (object $r): array => [
                'id' => (int) $r->id, 'reference' => $r->reference, 'date' => substr((string) $r->date, 0, 10), 'description' => $r->description,
                'journal' => $r->journal, 'postedBy' => $r->posted_by !== null ? (int) $r->posted_by : null, 'amount' => Money::of($r->amount),
            ])->values()->all();
    }
}
