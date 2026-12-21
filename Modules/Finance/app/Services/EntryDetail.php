<?php

namespace Modules\Finance\Services;

use Illuminate\Support\Facades\DB;

/** One journal entry with its lines, where it came from and what happened to it. */
final class EntryDetail
{
    /** @return array<string, mixed>|null */
    public function find(int $organizationId, int $entityId, int $entryId): ?array
    {
        $entry = DB::table('journal_entries')->where('organization_id', $organizationId)->where('legal_entity_id', $entityId)->where('id', $entryId)->first();
        if ($entry === null) {
            return null;
        }
        $lines = DB::table('journal_lines as l')
            ->join('ledger_accounts as a', fn ($j) => $j->on('a.id', '=', 'l.ledger_account_id')->on('a.organization_id', '=', 'l.organization_id'))
            ->where('l.organization_id', $organizationId)->where('l.entry_id', $entryId)->orderBy('l.id')
            ->get(['l.id', 'l.ledger_account_id', 'a.code', 'a.name', 'a.display_name', 'l.memo', 'l.debit', 'l.credit', 'l.project_id']);
        $debits = $credits = '0.0000';
        $lineRows = [];
        foreach ($lines as $line) {
            $debits = Money::add($debits, Money::of($line->debit));
            $credits = Money::add($credits, Money::of($line->credit));
            $lineRows[] = [
                'id' => (int) $line->id,
                'accountId' => (int) $line->ledger_account_id,
                'account' => $line->code.' · '.($line->display_name ?? $line->name),
                'memo' => $line->memo,
                'debit' => Money::of($line->debit),
                'credit' => Money::of($line->credit),
                'projectId' => $line->project_id !== null ? (int) $line->project_id : null,
            ];
        }

        $reversedBy = DB::table('journal_entries')->where('organization_id', $organizationId)->where('reversal_of_id', $entryId)->where('status', 'posted')->first(['id', 'reference', 'transaction_date', 'posted_by', 'posted_at']);
        $original = $entry->reversal_of_id !== null
            ? DB::table('journal_entries')->where('organization_id', $organizationId)->where('id', $entry->reversal_of_id)->first(['id', 'reference'])
            : null;
        $state = $entry->status === 'void' ? 'discarded' : ($entry->status === 'posted' && $reversedBy !== null ? 'reversed' : $entry->status);

        $sources = [];
        foreach ([
            ['invoices', 'invoice', 'Invoice', 'invoices'],
            ['payments', 'payment', 'Receipt', 'invoices'],
            ['bank_transactions', 'bank', 'Bank transaction', 'banking'],
            ['vouchers', 'voucher', 'Payroll voucher', 'journals'],
        ] as [$table, $kind, $label, $section]) {
            foreach (DB::table($table)->where('organization_id', $organizationId)->where('entry_id', $entryId)->limit(3)->get(['id', 'reference']) as $row) {
                $sources[] = ['kind' => $kind, 'label' => $label, 'reference' => str_starts_with((string) $row->reference, 'DRAFT-') ? 'Draft' : $row->reference, 'section' => $section];
            }
        }

        $period = DB::table('fiscal_periods')->where('organization_id', $organizationId)->where('id', $entry->period_id)->first(['starts', 'ends', 'status']);
        $activity = [['at' => (string) $entry->created_at, 'by' => null, 'text' => $entry->status === 'draft' ? 'Draft saved' : 'Entry created']];
        if ($entry->posted_at !== null) {
            $activity[] = ['at' => (string) $entry->posted_at, 'by' => $entry->posted_by !== null ? (int) $entry->posted_by : null, 'text' => 'Posted as '.$entry->reference];
        }
        if ($reversedBy !== null) {
            $activity[] = ['at' => (string) $reversedBy->posted_at, 'by' => $reversedBy->posted_by !== null ? (int) $reversedBy->posted_by : null, 'text' => 'Reversed by '.$reversedBy->reference];
        }
        usort($activity, static fn (array $a, array $b): int => strcmp($a['at'], $b['at']));

        return [
            'id' => (int) $entry->id,
            'reference' => $entry->reference,
            'isDraft' => $entry->status === 'draft',
            'state' => $state,
            'date' => substr((string) $entry->transaction_date, 0, 10),
            'description' => $entry->description,
            'journal' => $entry->journal_code,
            'kind' => $entry->kind,
            'currency' => $entry->currency,
            'postedBy' => $entry->posted_by !== null ? (int) $entry->posted_by : null,
            'periodId' => (int) $entry->period_id,
            'periodOpen' => $period !== null && $period->status === 'open',
            'lines' => $lineRows,
            'debits' => $debits,
            'credits' => $credits,
            'sources' => $sources,
            'reversedBy' => $reversedBy !== null ? ['id' => (int) $reversedBy->id, 'reference' => $reversedBy->reference] : null,
            'reversalOf' => $original !== null ? ['id' => (int) $original->id, 'reference' => $original->reference] : null,
            'canReverse' => $entry->status === 'posted' && $entry->reversal_of_id === null && $reversedBy === null,
            'activity' => $activity,
        ];
    }
}
