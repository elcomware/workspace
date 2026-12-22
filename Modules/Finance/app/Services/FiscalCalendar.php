<?php

namespace Modules\Finance\Services;

use App\Contracts\Calendar\AccountingYears;
use App\Contracts\Calendar\AccountingYearWindow;
use App\Support\FiscalYearBounds;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\FiscalPeriod;

/** Month periods of an entity's fiscal years. */
final class FiscalCalendar
{
    /** First day of the fiscal year that contains a date. */
    public static function yearStart(string $date, int $startMonth): Carbon
    {
        return FiscalYearBounds::start($date, $startMonth);
    }

    public function __construct(private readonly AccountingYears $years) {}

    public function window(int $org, int $entity, string $date, int $existingMonth): ?AccountingYearWindow
    {
        $known = $this->years->resolve($org, $entity, $date);
        if ($known !== null || $this->years->baseline($org, $entity) !== null) {
            return $known;
        }

        return self::regularWindow($date, $existingMonth);
    }

    private static function regularWindow(string $date, int $month): AccountingYearWindow
    {
        $start = self::yearStart($date, $month);

        return new AccountingYearWindow($start->toDateString(), $start->copy()->addYear()->subDay()->toDateString(), $month, false);
    }

    /**
     * Group a period list without re-reading the entity timeline for each period.
     *
     * @param  list<array{starts:string,ends:string}>  $dates
     * @return list<?AccountingYearWindow>
     */
    public function periodWindows(int $org, int $entity, int $existingMonth, array $dates): array
    {
        $timeline = $this->years->timeline($org, $entity);
        $latest = $timeline === [] ? null : $timeline[array_key_last($timeline)];
        $slices = [];
        foreach ($dates as $period) {
            $start = $period['starts'];
            $end = $period['ends'];
            $window = null;
            if ($latest === null || $start > $latest->end) {
                $window = self::regularWindow($start, $latest->startMonth ?? $existingMonth);
            } else {
                foreach ($timeline as $known) {
                    if ($start < $known->start) {
                        break;
                    }
                    if ($start <= $known->end) {
                        $window = $known;
                        break;
                    }
                }
            }
            $slices[] = $window !== null && $end <= $window->end ? $window : null;
        }

        return $slices;
    }

    public function reportStart(int $org, int $entity, string $date, int $existingMonth, ?int $account = null): string
    {
        return $this->window($org, $entity, $date, $existingMonth)->start
            ?? throw new AccountingYearNotRecorded($entity, $date, $account);
    }

    /** Creates periods only within the selected window. Existing open or closed periods stay intact. */
    public function ensureYear(int $organizationId, int $entityId, string $date, int $startMonth): void
    {
        $year = $this->window($organizationId, $entityId, $date, $startMonth);
        if ($year === null) {
            throw ValidationException::withMessages(['date' => __('No accounting year is recorded for this date.')]);
        }

        $this->ensureWindow($organizationId, $entityId, $year);
    }

    /** Populate a window already resolved while its legal entity was locked. */
    public function ensureWindow(int $organizationId, int $entityId, AccountingYearWindow $year): void
    {
        foreach ($this->missingIntervals($organizationId, $entityId, $year) as $period) {
            FiscalPeriod::create([
                'organization_id' => $organizationId,
                'legal_entity_id' => $entityId,
                'starts' => $period['starts'],
                'ends' => $period['ends'],
                'status' => 'open',
                'closed_by' => null,
            ]);
        }
    }

    /** Read-only check used to avoid taking a write lock for an already complete window. */
    public function hasMissingPeriods(int $organizationId, int $entityId, AccountingYearWindow $year): bool
    {
        return $this->missingIntervals($organizationId, $entityId, $year) !== [];
    }

    /** @return list<array{starts: string, ends: string}> */
    private function missingIntervals(int $organizationId, int $entityId, AccountingYearWindow $year): array
    {
        $existing = FiscalPeriod::query()->ofEntity($organizationId, $entityId)
            ->whereDate('ends', '>=', $year->start)
            ->whereDate('starts', '<=', $year->end)
            ->get(['starts', 'ends']);

        $missing = [];
        $cursor = Carbon::parse($year->start)->startOfDay();
        while ($cursor->toDateString() <= $year->end) {
            $from = $cursor->toDateString();
            $to = min($cursor->copy()->endOfMonth()->toDateString(), $year->end);
            $overlaps = $existing->contains(static fn (FiscalPeriod $p): bool => $p->starts->toDateString() <= $to && $p->ends->toDateString() >= $from);
            if (! $overlaps) {
                $missing[] = ['starts' => $from, 'ends' => $to];
            }
            $cursor->addMonthNoOverflow()->startOfMonth();
        }

        return $missing;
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
