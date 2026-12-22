<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('db:index-audit')]
#[Description('Read-only PostgreSQL audit of foreign keys without a supporting B-tree index in the current schema.')]
final class IndexAudit extends Command
{
    public function handle(): int
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->error('The foreign-key index audit requires PostgreSQL.');

            return self::FAILURE;
        }

        // Equality checks on every referencing column can use any ordering of
        // those columns in the leading B-tree keys; INCLUDE columns, partial,
        // invalid and not-yet-ready indexes do not count.
        $missing = DB::select(<<<'SQL'
            SELECT c.relname AS table_name, f.conname AS constraint_name,
                string_agg(a.attname, ', ' ORDER BY k.ordinality) AS columns
            FROM pg_constraint f
            JOIN pg_class c ON c.oid = f.conrelid
            JOIN pg_namespace n ON n.oid = c.relnamespace
            CROSS JOIN LATERAL unnest(f.conkey) WITH ORDINALITY AS k(attnum, ordinality)
            JOIN pg_attribute a ON a.attrelid = c.oid AND a.attnum = k.attnum
            WHERE f.contype = 'f' AND n.nspname = current_schema()
              AND NOT EXISTS (
                  SELECT 1 FROM pg_index i
                  JOIN pg_class ic ON ic.oid = i.indexrelid
                  JOIN pg_am am ON am.oid = ic.relam
                  WHERE i.indrelid = f.conrelid
                    AND i.indisvalid AND i.indisready AND i.indislive
                    AND i.indpred IS NULL AND am.amname = 'btree'
                    AND i.indnkeyatts >= cardinality(f.conkey)
                    AND ARRAY(
                        SELECT v.attnum FROM unnest(i.indkey::smallint[]) WITH ORDINALITY v(attnum, ord)
                        WHERE v.ord <= cardinality(f.conkey) ORDER BY v.attnum
                    ) = ARRAY(SELECT x FROM unnest(f.conkey) x ORDER BY x)
              )
            GROUP BY c.relname, f.conname
            ORDER BY c.relname, f.conname
            SQL);

        if ($missing !== []) {
            $this->table(['Table', 'Foreign key', 'Columns'], array_map(
                fn (object $row): array => array_values(get_object_vars($row)),
                $missing,
            ));
        }
        $this->line('Missing foreign-key indexes: '.count($missing));

        return $missing === [] ? self::SUCCESS : self::FAILURE;
    }
}
