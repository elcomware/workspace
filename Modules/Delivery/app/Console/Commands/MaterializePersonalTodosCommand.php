<?php

namespace Modules\Delivery\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Jobs\MaterializePersonalTodos;

final class MaterializePersonalTodosCommand extends Command
{
    protected $signature = 'personal-todos:materialize';

    protected $description = 'Prepare the next dates of personal recurring to-dos';

    public function handle(): int
    {
        $candidates = DB::table('personal_todo_series as s')
            ->join('memberships as m', fn ($join) => $join->on('m.organization_id', 's.organization_id')->on('m.id', 's.owner_membership_id'))
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.status', 'active')->whereNotNull('u.email_verified_at')
            ->whereNull('s.archived_at')->where('s.next_scan_on', '<=', now('UTC')->addDays(42)->toDateString())
            ->orderBy('s.next_scan_on')->orderBy('s.id')->limit(200)->get(['s.organization_id', 's.id']);
        foreach ($candidates as $series) {
            MaterializePersonalTodos::dispatch((int) $series->organization_id, (int) $series->id);
        }

        return self::SUCCESS;
    }
}
