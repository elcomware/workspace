<?php

namespace Modules\Finance\Services;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\FiscalPeriod;

/** Month periods of an entity's fiscal years. */
final class FiscalCalendar
{
    /** First day of the fiscal year that contains a date. */
    public static function yearStart(string $date, int $startMonth): Carbon
    {
        $day = Carbon::parse($date)->startOfDay();
        $year = $day->month >= $startMonth ? $day->year : $day->year - 1;

        return Carbon::create($year, $startMonth, 1)->startOfDay();
    }

    /** Creates the twelve month periods of the fiscal year that contains a date, skipping months that already have a period. */
    public function ensureYear(int $organizationId, int $entityId, string $date, int $startMonth): void
    {
        $start = self::yearStart($date, $startMonth);
        $existing = FiscalPeriod::query()->ofEntity($organizationId, $entityId)
            ->whereDate('ends', '>=', $start->toDateString())
            ->whereDate('starts', '<=', $start->copy()->addYear()->subDay()->toDateString())
            ->get(['starts', 'ends']);

        for ($i = 0; $i < 12; $i++) {
            $from = $start->copy()->addMonthsNoOverflow($i)->startOfMonth();
            $to = $from->copy()->endOfMonth()->startOfDay();
            $overlaps = $existing->contains(fn (FiscalPeriod $p): bool => $p->starts->lte($to) && $p->ends->gte($from));
            if (! $overlaps) {
                FiscalPeriod::create([
                    'organization_id' => $organizationId,
                    'legal_entity_id' => $entityId,
                    'starts' => $from->toDateString(),
                    'ends' => $to->toDateString(),
                    'status' => 'open',
                    'closed_by' => null,
                ]);
            }
        }
    }

    /** The period that contains a date; the fiscal year's periods are created when none exists yet. */
    public function periodFor(int $organizationId, int $entityId, string $date, int $startMonth): FiscalPeriod
    {
        $find = fn (): ?FiscalPeriod => FiscalPeriod::query()->ofEntity($organizationId, $entityId)
            ->whereDate('starts', '<=', $date)->whereDate('ends', '>=', $date)->orderBy('starts', 'desc')->first();
        $period = $find();
        if (! $period instanceof FiscalPeriod) {
            $this->ensureYear($organizationId, $entityId, $date, $startMonth);
            $period = $find();
        }
        if (! $period instanceof FiscalPeriod) {
            throw ValidationException::withMessages(['date' => 'There is no fiscal period for this date.']);
        }

        return $period;
    }
}
