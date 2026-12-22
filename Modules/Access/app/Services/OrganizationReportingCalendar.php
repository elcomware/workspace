<?php

namespace Modules\Access\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Company reporting dates only. This service does not govern accounting or pay periods.
 *
 * @phpstan-type Rule array{startMonth:int,effectiveFrom:string}
 * @phpstan-type Window array{start:string,end:string,startMonth:int}
 */
final class OrganizationReportingCalendar
{
    public function rules(int $organizationId): Builder
    {
        return DB::table('organization_reporting_year_rules')->where('organization_id', $organizationId);
    }

    /** @return array{current:?Window,scheduled:?Window,history:list<Rule>} */
    public function state(int $organizationId, string $date): array
    {
        $rows = $this->rules($organizationId)->orderByDesc('effective_from')->limit(50)->get();
        $current = $rows->first(static fn (stdClass $rule): bool => $rule->effective_from <= $date);
        $scheduled = $rows->first(static fn (stdClass $rule): bool => $rule->effective_from > $date);

        return [
            'current' => $current === null ? null : self::window($date, (int) $current->start_month, (string) $current->effective_from),
            'scheduled' => $scheduled === null ? null : self::window((string) $scheduled->effective_from, (int) $scheduled->start_month, (string) $scheduled->effective_from),
            'history' => array_values($rows->map(static fn (stdClass $rule): array => [
                'startMonth' => (int) $rule->start_month,
                'effectiveFrom' => (string) $rule->effective_from,
            ])->all()),
        ];
    }

    /** @return Window|null */
    public function resolve(int $organizationId, string $date): ?array
    {
        $rule = $this->rules($organizationId)->where('effective_from', '<=', $date)->orderByDesc('effective_from')->first();

        return $rule === null ? null : self::window($date, (int) $rule->start_month, (string) $rule->effective_from);
    }

    /** @return Window */
    public static function window(string $date, int $month, ?string $firstEffective = null): array
    {
        $day = CarbonImmutable::parse($date);
        $start = CarbonImmutable::create($day->year - (int) ($day->month < $month), $month, 1)->toDateString();
        $end = CarbonImmutable::parse($start)->addYear()->subDay()->toDateString();

        return ['start' => max($start, $firstEffective ?? $start), 'end' => $end, 'startMonth' => $month];
    }
}
