<?php

namespace Modules\Access\Services\Contracts;

use App\Contracts\Calendar\AccountingYears;
use App\Contracts\Calendar\AccountingYearWindow;
use App\Support\FiscalYearBounds;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class DatabaseAccountingYears implements AccountingYears
{
    public function resolve(int $organizationId, int $entityId, string $date): ?AccountingYearWindow
    {
        if (! self::validDate($date)) {
            return null;
        }
        $row = $this->windows($organizationId, $entityId)->where('starts_on', '<=', $date)->orderByDesc('starts_on')->first();
        if ($row === null) {
            return null;
        }
        if ($date <= $row->ends_on) {
            $window = self::record($row);

            return self::validDate($window->start) && self::validDate($window->end) ? $window : null;
        }

        // Only project after the last confirmed year, not into a gap within confirmed history.
        if ($this->windows($organizationId, $entityId)->where('starts_on', '>', $date)->exists()) {
            return null;
        }

        return self::projectSupported($date, (int) $row->start_month);
    }

    public function timeline(int $organizationId, int $entityId): array
    {
        return array_values($this->windows($organizationId, $entityId)->orderBy('starts_on')->get()->map(self::record(...))->all());
    }

    public function baseline(int $organizationId, int $entityId): ?AccountingYearWindow
    {
        $row = $this->windows($organizationId, $entityId)->orderBy('starts_on')->first();

        return $row === null ? null : self::record($row);
    }

    /**
     * @param  list<int>  $entityIds
     * @return array<int, array{past:?AccountingYearWindow, future:?AccountingYearWindow, hasFuture:bool}>
     */
    public function adjacent(int $organizationId, array $entityIds, string $date): array
    {
        if ($entityIds === []) {
            return [];
        }
        $ranked = DB::table('entity_accounting_year_windows')->where('organization_id', $organizationId)
            ->whereIntegerInRaw('legal_entity_id', $entityIds)
            ->select(['legal_entity_id', 'starts_on', 'ends_on', 'start_month'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY legal_entity_id, CASE WHEN starts_on <= ? THEN 0 ELSE 1 END
                ORDER BY CASE WHEN starts_on <= ? THEN starts_on END DESC, starts_on ASC) AS calendar_rank', [$date, $date]);
        $adjacent = [];
        foreach (DB::query()->fromSub($ranked, 'ranked_window')->where('calendar_rank', 1)->get() as $row) {
            $id = (int) $row->legal_entity_id;
            $adjacent[$id] ??= ['past' => null, 'future' => null, 'hasFuture' => false];
            $side = $row->starts_on <= $date ? 'past' : 'future';
            $adjacent[$id]['hasFuture'] = $adjacent[$id]['hasFuture'] || $side === 'future';
            $window = self::record($row);
            if (self::validDate($window->start) && self::validDate($window->end)) {
                $adjacent[$id][$side] = $window;
            }
        }

        return $adjacent;
    }

    public function windows(int $organizationId, int $entityId): Builder
    {
        return DB::table('entity_accounting_year_windows')->where('organization_id', $organizationId)->where('legal_entity_id', $entityId);
    }

    public static function projectSupported(string $date, int $startMonth): ?AccountingYearWindow
    {
        if (! self::validDate($date)) {
            return null;
        }
        $window = self::project($date, $startMonth);

        return self::validDate($window->start) && self::validDate($window->end) ? $window : null;
    }

    private static function validDate(string $date): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) === 1
            && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    }

    public static function project(string $date, int $startMonth): AccountingYearWindow
    {
        $start = FiscalYearBounds::start($date, $startMonth);

        return new AccountingYearWindow($start->toDateString(), $start->copy()->addYear()->subDay()->toDateString(), $startMonth, false);
    }

    private static function record(stdClass $row): AccountingYearWindow
    {
        return new AccountingYearWindow((string) $row->starts_on, (string) $row->ends_on, (int) $row->start_month, true);
    }
}
