<?php

namespace Modules\Finance\Services;

use App\Contracts\Finance\ProjectExpenses;
use Illuminate\Support\Facades\DB;

final class PostedProjectExpenses implements ProjectExpenses
{
    public function daily(int $organizationId, ?int $detailProject = null): iterable
    {
        $rows = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.entry_id')->join('ledger_accounts as a', 'a.id', '=', 'l.ledger_account_id')
            ->where('l.organization_id', $organizationId)->whereNotNull('l.project_id')->where('a.category', 'expense')->where('e.status', 'posted')
            ->when($detailProject !== null, fn ($query) => $query
                ->selectRaw("case when l.project_id = ? then e.reference || ' · ' || e.description end as expense_title", [$detailProject])
                ->groupBy('expense_title'))
            ->groupBy('l.project_id', 'e.transaction_date')->selectRaw('l.project_id,e.transaction_date as day,sum(l.debit-l.credit) as amount')->get();
        foreach ($rows as $row) {
            yield (object) ['title' => $row->expense_title ?? null, 'project_id' => (int) $row->project_id, 'day' => (string) $row->day, 'amount' => (float) $row->amount];
        }
    }
}
