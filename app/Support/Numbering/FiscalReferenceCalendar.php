<?php

namespace App\Support\Numbering;

use App\Contracts\Calendar\AccountingYears;
use App\Contracts\Calendar\AccountingYearWindow;
use App\Support\FiscalYearBounds;
use Carbon\CarbonImmutable;

final class FiscalReferenceCalendar
{
    public function __construct(private readonly AccountingYears $years) {}

    public function window(int $org, int $entity, CarbonImmutable $date, int $existingMonth): ?AccountingYearWindow
    {
        $dateString = $date->toDateString();
        $resolved = $this->years->resolve($org, $entity, $dateString);
        if ($resolved !== null || $this->years->baseline($org, $entity) !== null) {
            return $resolved;
        }

        return self::legacyWindow($date, $existingMonth);
    }

    private static function legacyWindow(CarbonImmutable $date, int $existingMonth): AccountingYearWindow
    {
        $start = FiscalYearBounds::start($date->toDateString(), $existingMonth);

        return new AccountingYearWindow($start->toDateString(), $start->copy()->addYear()->subDay()->toDateString(), $existingMonth, false);
    }

    public static function label(AccountingYearWindow $window): int
    {
        return (int) substr($window->start, 0, 4);
    }

    /**
     * @return array{
     *     today:array{date:CarbonImmutable,year:?int},
     *     calendar:array{date:CarbonImmutable,year:?int},
     *     fiscal:?array{date:CarbonImmutable,year:?int}
     * }
     */
    public function samples(int $org, ?int $entity, int $existingMonth, CarbonImmutable $now): array
    {
        // Resolve setup once for the entire settings example. A confirmed calendar
        // must never fall back when a date has no recorded window.
        $hasBaseline = $entity !== null && $this->years->baseline($org, $entity) !== null;
        $windowAt = fn (CarbonImmutable $date): ?AccountingYearWindow => $entity === null ? null
            : ($hasBaseline ? $this->years->resolve($org, $entity, $date->toDateString()) : self::legacyWindow($date, $existingMonth));
        $today = $windowAt($now);
        $january = $now->addYear()->startOfYear();
        $calendarNext = $today !== null && $january->toDateString() <= $today->end ? $today : $windowAt($january);
        $next = null;
        if ($today !== null) {
            $nextDate = CarbonImmutable::parse($today->end)->addDay();
            $nextWindow = $nextDate->equalTo($january) ? $calendarNext : $windowAt($nextDate);
            if ($nextWindow !== null && $nextWindow->start === $nextDate->toDateString()) {
                $next = ['date' => $nextDate, 'year' => self::label($nextWindow)];
            }
        }

        return [
            'today' => ['date' => $now, 'year' => $today === null ? null : self::label($today)],
            'calendar' => ['date' => $january, 'year' => $calendarNext === null ? null : self::label($calendarNext)],
            'fiscal' => $next,
        ];
    }
}
