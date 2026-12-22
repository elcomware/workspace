<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** The legal entity's financial year, shared by accounting and effective-dated policy. */
final class FiscalYearBounds
{
    public static function start(string $date, int $startMonth): Carbon
    {
        $day = Carbon::parse($date)->startOfDay();
        $year = $day->month >= $startMonth ? $day->year : $day->year - 1;

        return Carbon::create($year, $startMonth, 1)->startOfDay();
    }
}
