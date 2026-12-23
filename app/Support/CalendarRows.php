<?php

namespace App\Support;

use App\Contracts\Calendar\CalendarCursor;
use App\Contracts\Calendar\CalendarKind;
use App\Contracts\Calendar\CalendarSource;
use App\Contracts\Calendar\CalendarWindow;
use Illuminate\Database\Query\Builder;
use InvalidArgumentException;

final class CalendarRows
{
    /**
     * Call after module-owned tenant and viewer predicates. SQL identifiers
     * are source constants, never input from a URL or database record.
     *
     * @param  literal-string  $date
     * @param  literal-string  $id
     */
    public static function page(Builder $query, string $date, string $id, CalendarKind $kind, CalendarWindow $window, ?CalendarCursor $after, int $limit): Builder
    {
        if ($limit < 1 || $limit > CalendarSource::MAX_BATCH) {
            throw new InvalidArgumentException('The calendar source read limit is out of bounds.');
        }

        // SQLite date columns can contain either a bare date or an Eloquent
        // timestamp string. PostgreSQL DATE returns the bare civil date.
        // Use date comparison/order so ties and the inclusive last day agree.
        $query->whereDate($date, '>=', $window->first)->whereDate($date, '<=', $window->last);

        if ($after !== null) {
            $kindOrder = strcmp($kind->value, $after->kind->value);
            if ($kindOrder === 0) {
                $query->where(fn (Builder $q) => $q->whereDate($date, '>', $after->date)
                    ->orWhere(fn (Builder $sameDay) => $sameDay->whereDate($date, $after->date)->where($id, '>', $after->id)));
            } else {
                $query->whereDate($date, $kindOrder < 0 ? '>' : '>=', $after->date);
            }
        }

        return $query->orderByRaw('date('.$date.')')->orderBy($id)->limit($limit);
    }
}
