<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Aggregate-only operator diagnostic; never lists addresses or changes any user. */
final class AuditNormalizedEmails extends Command
{
    protected $signature = 'workspace:audit-normalized-emails';

    protected $description = 'Count normalized-email collisions without displaying user identities';

    public function handle(): int
    {
        if (! in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            $this->error('Normalized email audit requires PostgreSQL or SQLite.');

            return self::FAILURE;
        }
        $duplicates = DB::table('users')->selectRaw('lower(email) as normalized, COUNT(*) as duplicate_count')->groupByRaw('lower(email)')->havingRaw('COUNT(*) > 1');
        $counts = DB::query()->fromSub($duplicates, 'collisions')->selectRaw('COUNT(*) as collision_groups, COALESCE(SUM(duplicate_count), 0) as affected_users')->first();
        $groups = (int) ($counts->collision_groups ?? 0);
        $users = (int) ($counts->affected_users ?? 0);
        $this->line(sprintf('%d duplicate groups, %d affected users.', $groups, $users));
        if ($groups > 0) {
            $this->warn('Operator review required; no user rows changed.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
