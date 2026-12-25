<?php

namespace App\Support;

use App\Contracts\Portal\ClientDocumentCursor;
use App\Contracts\Portal\ClientDocumentKind;
use Illuminate\Database\Query\Builder;

/** Stable date-granularity cursor across independently owned document kinds. */
final class ClientDocumentQuery
{
    /**
     * Column expressions are fixed by the calling source, never request text.
     *
     * @param  literal-string  $date
     * @param  literal-string  $id
     */
    public static function order(Builder $query, ClientDocumentKind $kind, string $date, string $id, ?ClientDocumentCursor $after): Builder
    {
        if ($after !== null) {
            $relation = strcmp($kind->value, $after->kind->value);
            if ($relation !== 0) {
                // Kinds sort descending for rows on the same calendar date.
                $query->whereRaw($date.($relation < 0 ? ' <= ?' : ' < ?'), [$after->date]);
            } else {
                $query->where(fn (Builder $q) => $q->whereRaw($date.' < ?', [$after->date])->orWhere(fn (Builder $same) => $same->whereRaw($date.' = ?', [$after->date])->where($id, '<', $after->id)));
            }
        }

        return $query->orderByRaw($date.' DESC')->orderByDesc($id);
    }

    /** @param list<literal-string> $columns */
    public static function search(Builder $query, string $search, array $columns): Builder
    {
        if ($search !== '') {
            $needle = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $q) use ($columns, $needle): void {
                foreach ($columns as $column) {
                    $q->orWhereRaw("lower({$column}) like ? escape '!'", [$needle]);
                }
            });
        }

        return $query;
    }
}
