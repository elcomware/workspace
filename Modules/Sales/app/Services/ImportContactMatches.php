<?php

namespace Modules\Sales\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Authoritative historical match for batch imports, not the advisory contact directory. */
final class ImportContactMatches
{
    /** @param list<string> $contacts
     * @return array<int|string, true>
     */
    public function known(int $organizationId, array $contacts): array
    {
        $requested = [];
        foreach ($contacts as $contact) {
            $requested[self::key($contact)] = true;
        }
        if ($requested === []) {
            return [];
        }

        $keys = array_map(strval(...), array_keys($requested));
        $query = DB::table('enquiries')->where('organization_id', $organizationId)->select(['id', 'email', 'phone']);
        $driver = DB::getDriverName();
        // Invalid UTF-8 / NUL request keys cannot be bound to PostgreSQL text.
        // Retain the original exact matching semantics for exceptional input.
        $safe = collect($keys)->every(fn (string $key): bool => mb_check_encoding($key, 'UTF-8') && ! str_contains($key, "\0"));

        if ($safe && in_array($driver, ['pgsql', 'sqlite'], true)) {
            $query->where(function (Builder $candidate) use ($keys, $driver): void {
                $marks = implode(',', array_fill(0, count($keys), '?'));
                foreach (['email', 'phone'] as $column) {
                    $trimmed = $driver === 'pgsql'
                        ? "lower(btrim({$column}, chr(9)||chr(10)||chr(11)||chr(13)||' ') COLLATE \"C\")"
                        : "lower(trim({$column}, char(9)||char(10)||char(11)||char(13)||' '))";
                    $phone = $column;
                    foreach (['+', ' ', '(', ')', '.', '-'] as $separator) {
                        $phone = "replace({$phone}, '{$separator}', '')";
                    }
                    $newline = $driver === 'pgsql' ? 'chr(10)' : 'char(10)';
                    $phone = "replace({$phone}, {$newline}, '')";
                    $phoneKey = "case when substr({$phone}, 1, 2) = '00' then substr({$phone}, 3) else {$phone} end";
                    $candidate->orWhereRaw("{$trimmed} in ({$marks})", $keys)
                        ->orWhereRaw("({$phoneKey}) in ({$marks})", $keys);
                    if ($driver === 'sqlite') {
                        // SQLite text functions have different embedded-NUL behavior.
                        $candidate->orWhereRaw("instr({$column}, char(0)) > 0");
                    }
                }
            });
        }

        // SQL finds a superset, never decides a match. Neither historical status nor
        // channel is a filter: the original import inspected both raw columns.
        $known = [];
        foreach ($query->lazyById(200) as $row) {
            foreach ([$row->email, $row->phone] as $value) {
                if (is_string($value) && $value !== '') {
                    $key = self::key($value);
                    if (isset($requested[$key])) {
                        $known[$key] = true;
                    }
                }
            }
            if (count($known) === count($requested)) {
                break;
            }
        }

        return $known;
    }

    public static function key(string $contact): string
    {
        return preg_match('/^\+?[\d ().-]+$/', $contact) === 1
            ? (string) preg_replace('/^00/', '', (string) preg_replace('/\D/', '', $contact))
            : strtolower(trim($contact));
    }
}
