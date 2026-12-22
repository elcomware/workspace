<?php

namespace Modules\Finance\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The journal as a server-mode table: search, filters, sort and paging are done in the database. */
final class JournalList
{
    public const array JOURNALS = ['VT' => 'Sales (VT)', 'AC' => 'Purchases (AC)', 'BQ' => 'Bank (BQ)', 'CA' => 'Cash (CA)', 'OD' => 'Miscellaneous (OD)'];

    public const array STATES = ['draft' => 'Draft', 'posted' => 'Posted', 'reversed' => 'Reversed', 'discarded' => 'Discarded'];

    /** @return array{rows: list<array<string, mixed>>, serverState: array<string, mixed>} */
    public function page(Request $request, int $organizationId, int $entityId): array
    {
        $page = max(1, $request->integer('page', 1));
        $perPage = max(5, min(100, $request->integer('per_page', 20)));
        $search = mb_strtolower(trim($request->string('search')->toString()));
        $sortKey = $request->string('sort', 'date')->toString();
        $dir = $request->string('dir')->toString() === 'asc' ? 'asc' : 'desc';
        $filters = $this->filters($request->input('filters', []));
        $periodId = $request->integer('period') ?: null;
        $accountId = $request->integer('account') ?: null;

        $base = DB::table('journal_entries as e')
            ->where('e.organization_id', $organizationId)->where('e.legal_entity_id', $entityId)
            ->when($periodId !== null, fn ($q) => $q->where('e.period_id', $periodId))
            ->when($accountId !== null, fn ($q) => $q->whereExists(fn ($s) => $s->selectRaw('1')->from('journal_lines as f')
                ->whereColumn('f.entry_id', 'e.id')->whereColumn('f.organization_id', 'e.organization_id')->where('f.ledger_account_id', $accountId)));

        $rowsSql = (clone $base)->selectRaw(
            'e.id, e.reference, e.transaction_date as date, e.description, e.journal_code as journal, e.currency, e.posted_by, e.period_id, e.reversal_of_id,'
            ." CASE WHEN e.status = 'void' THEN 'discarded'"
            ." WHEN e.status = 'posted' AND EXISTS (SELECT 1 FROM journal_entries r WHERE r.organization_id = e.organization_id AND r.reversal_of_id = e.id AND r.status = 'posted') THEN 'reversed'"
            .' ELSE e.status END as state,'
            .' (SELECT COALESCE(SUM(l.debit), 0) FROM journal_lines l WHERE l.organization_id = e.organization_id AND l.entry_id = e.id) as amount'
        );
        $all = DB::query()->fromSub($rowsSql, 'x');

        $facets = [];
        foreach (['journal', 'state'] as $column) {
            $facets[$column === 'state' ? 'status' : $column] = (clone $all)->selectRaw("x.{$column} as value, count(*) as aggregate")->groupBy("x.{$column}")->orderBy("x.{$column}")->get()
                ->map(static fn (object $r): array => ['value' => (string) $r->value, 'count' => (int) $r->aggregate])->all();
        }

        $query = clone $all;
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($q) => $q->whereRaw('lower(x.description) like ?', [$like])->orWhereRaw('lower(x.reference) like ?', [$like]));
        }
        if (! empty($filters['journal'])) {
            $query->whereIn('x.journal', $filters['journal']);
        }
        if (! empty($filters['status'])) {
            $query->whereIn('x.state', $filters['status']);
        } else {
            $query->where('x.state', '<>', 'discarded');
        }

        $total = (clone $query)->count();
        $page = min($page, max(1, (int) ceil($total / $perPage)));
        $column = match ($sortKey) {
            'reference' => 'x.reference', 'description' => 'x.description', 'journal' => 'x.journal', 'amount' => 'x.amount', 'status' => 'x.state', default => 'x.date',
        };
        $items = $query->orderBy($column, $dir)->orderByDesc('x.id')->forPage($page, $perPage)->get();

        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                'id' => (int) $item->id,
                'reference' => $item->reference,
                'date' => substr((string) $item->date, 0, 10),
                'description' => $item->description,
                'journal' => $item->journal,
                'amount' => Money::of($item->amount),
                'currency' => $item->currency,
                'state' => $item->state,
                'postedBy' => $item->posted_by !== null ? (int) $item->posted_by : null,
                'reversalOf' => $item->reversal_of_id !== null ? (int) $item->reversal_of_id : null,
            ];
        }

        return [
            'rows' => $rows,
            'serverState' => [
                'total' => $total,
                'page' => $page,
                'perPage' => $perPage,
                'sort' => ['key' => $sortKey, 'dir' => $dir],
                'search' => $search,
                'filters' => $filters === [] ? new \stdClass : $filters,
                'facets' => $facets,
            ],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function filters(mixed $raw): array
    {
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $key => $values) {
            if (! is_string($key) || ! in_array($key, ['journal', 'status'], true)) {
                continue;
            }
            $list = array_values(array_filter(array_map(static fn ($v): string => is_scalar($v) ? trim((string) $v) : '', is_array($values) ? $values : [$values]), static fn (string $v): bool => $v !== ''));
            if ($list !== []) {
                $out[$key] = $list;
            }
        }

        return $out;
    }
}
