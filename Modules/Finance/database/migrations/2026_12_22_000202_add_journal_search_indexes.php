<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Text search over the journal (reference and description) uses trigram indexes, so it stays fast on a long journal. */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE INDEX journal_entries_description_trgm ON journal_entries USING gin (lower(description) gin_trgm_ops)');
        DB::statement('CREATE INDEX journal_entries_reference_trgm ON journal_entries USING gin (lower(reference) gin_trgm_ops)');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('DROP INDEX IF EXISTS journal_entries_description_trgm');
        DB::statement('DROP INDEX IF EXISTS journal_entries_reference_trgm');
    }
};
