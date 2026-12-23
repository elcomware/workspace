<?php

namespace Modules\Strategy\Services;

use Illuminate\Support\Collection;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\KeyResult;
use Modules\Strategy\Models\Objective;

/**
 * Request-local, organisation-scoped indicator metadata and canonical evidence.
 * Pass explicitly to downstream readers; never cache across users or requests.
 *
 * @phpstan-type Row array{id:string,start:string,end:string,source:string,reducer:string,actual:string|null,numerator:string|null,denominator:string|null,scalar_sum:string|null,scalar_count:int,expected:int,received:int,pending:int,returned:int,overdue:bool,recorded_by:int|null,note:string}
 */
final readonly class IndicatorReportingSnapshot
{
    /**
     * @param  Collection<int,Objective>  $objectives
     * @param  Collection<int,Indicator>  $indicators
     * @param  array<int,list<Row>>  $series
     */
    private function __construct(public int $organizationId, public Collection $objectives, public Collection $indicators, private array $series, public string $asOf) {}

    public static function load(int $organizationId, AuthoritativeIndicatorReadings $readings): self
    {
        $objectives = Objective::query()
            ->join('annual_plans as ap', 'ap.id', '=', 'objectives.annual_plan_id')
            ->where('objectives.organization_id', $organizationId)
            ->whereNull('objectives.archived_at')
            ->orderBy('objectives.id')
            ->get(['objectives.*', 'ap.plan_id as plan_id', 'ap.year as plan_year', 'ap.unit_id as plan_unit_id']);
        $counts = KeyResult::query()->where('organization_id', $organizationId)
            ->whereIntegerInRaw('objective_id', $objectives->pluck('id')->all())
            ->selectRaw('objective_id, count(*) as c')->groupBy('objective_id')->pluck('c', 'objective_id');

        // Only an explicit thread key identifies the same goal in the same year.
        // Independent objectives may legitimately have the same title.
        $selected = [];
        foreach ($objectives as $objective) {
            $key = $objective->getAttribute('plan_id').':'.$objective->getAttribute('plan_year').':'.($objective->goal_key ?: 'objective-'.$objective->id);
            $rank = [$objective->perspective_id !== null ? 1 : 0, (int) $counts->get($objective->id, 0), $objective->id];
            if (! isset($selected[$key]) || $rank > $selected[$key]['rank']) {
                $selected[$key] = ['rank' => $rank, 'objective' => $objective];
            }
        }
        $objectives = collect(array_column($selected, 'objective'))->sortBy('id')->values();
        $indicators = Indicator::query()->where('organization_id', $organizationId)
            ->whereIntegerInRaw('objective_id', $objectives->pluck('id')->all())
            ->orderBy('id')->get();

        return new self($organizationId, $objectives, $indicators, $readings->series($organizationId, array_values($indicators->pluck('id')->all())), now()->toDateString());
    }

    /** @return list<Row> */
    public function rows(int $indicatorId): array
    {
        return $this->series[$indicatorId] ?? [];
    }

    public function actual(Indicator $indicator, string $start, string $end): ?float
    {
        if ($indicator->organization_id !== $this->organizationId) {
            return null;
        }
        $result = IndicatorPeriodResult::actual($this->rows($indicator->id), $indicator->method, $start, $end, $this->asOf);

        return $result === null ? null : (float) $result;
    }
}
