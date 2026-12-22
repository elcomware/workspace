<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The supported PostgreSQL database and SQLite tests both support
        // expression indexes. Deliberately non-unique: existing duplicates
        // remain untouched and the provider refuses ambiguous matches.
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('CREATE INDEX users_email_lower_idx ON users (lower(email))');
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX users_email_lower_idx');
        }
    }
};
