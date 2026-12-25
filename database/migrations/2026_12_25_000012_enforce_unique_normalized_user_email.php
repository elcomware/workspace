<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('Normalized email identity requires PostgreSQL or SQLite.');
        }
        DB::transaction(function () use ($driver): void {
            // Prevent concurrent user writes between aggregate preflight and index creation.
            if ($driver === 'pgsql') {
                DB::statement('LOCK TABLE users IN SHARE ROW EXCLUSIVE MODE');
            }
            $duplicates = DB::table('users')->selectRaw('lower(email) as normalized, COUNT(*) as duplicate_count')->groupByRaw('lower(email)')->havingRaw('COUNT(*) > 1');
            $counts = DB::query()->fromSub($duplicates, 'collisions')->selectRaw('COUNT(*) as collision_groups, COALESCE(SUM(duplicate_count), 0) as affected_users')->first();
            if ($counts !== null && (int) $counts->collision_groups > 0) {
                throw new RuntimeException(sprintf('Normalized email uniqueness requires operator review: %d duplicate groups, %d affected users. No user rows changed.', $counts->collision_groups, $counts->affected_users));
            }
            // Retain the existing non-unique lookup index for compatibility; no account rewrite.
            DB::statement('CREATE UNIQUE INDEX users_email_normalized_unique ON users (lower(email))');
        });
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS users_email_normalized_unique');
    }
};
