<?php

namespace Modules\Strategy\Services;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Strategy\Models\B4wPlanVersion;

/** Manager-only as-of preview; not a released score or a historical evidence snapshot. */
final class B4wAnnualEvidence
{
    public function __construct(private readonly B4wAnnualPlans $plans, private readonly AuthoritativeIndicatorReadings $readings, private readonly B4wScorer $scorer) {}

    /** @return array<string,mixed> */
    public function preview(Organization $org, Membership $actor, int $versionId): array
    {
        $this->plans->manager($org, $actor);
        $version = B4wPlanVersion::query()->where('organization_id', $org->id)->whereKey($versionId)->firstOrFail();
        $ids = DB::table('b4w_version_indicators')->where('organization_id', $org->id)->where('version_id', $versionId)->pluck('indicator_id')
            ->map(static fn (mixed $id): int => (int) $id)->all();
        $current = $this->plans->scopeIndicators($org->id, $version->annual_plan_id, array_values($ids))->get()->keyBy('id');
        $configs = $version->configuration;
        $compatible = [];
        foreach ($configs as $elements) {
            foreach ($elements as $element) {
                foreach ($element['leaves'] as $leaf) {
                    $id = $leaf['indicator'];
                    $indicator = $current->get($id);
                    if ($indicator !== null && $indicator->objective_id === $leaf['objective'] && $indicator->unit === $leaf['unit'] && $indicator->direction === $leaf['direction'] && $indicator->method === $leaf['method']) {
                        $compatible[$id] = true;
                    }
                }
            }
        }
        $asOf = now()->toDateString();
        // Do not split a legacy source at this boundary or substitute a
        // manual value for its indicator. Other indicators remain readable.
        $blocked = DB::table('indicator_source_periods as p')
            ->join('indicators as i', fn ($join) => $join->on('p.organization_id', 'i.organization_id')->on('p.indicator_id', 'i.id'))
            ->where('p.organization_id', $org->id)->whereIntegerInRaw('p.indicator_id', array_keys($compatible))
            ->where('p.period_start', '<=', $version->period_end)->where('p.period_end', '>=', $version->period_start)
            ->where(fn ($query) => $query->where('p.period_start', '<', $version->period_start)->orWhere('p.period_end', '>', $version->period_end)
                ->orWhereColumn('p.unit', '<>', 'i.unit')->orWhereColumn('p.direction', '<>', 'i.direction'))
            ->distinct()->pluck('p.indicator_id')->map(static fn (mixed $id): int => (int) $id)->all();
        $readable = array_diff_key($compatible, array_fill_keys($blocked, true));
        $series = $this->readings->series($org->id, array_keys($readable), $version->period_start, $version->period_end);
        $inputs = [];
        $basis = [];
        foreach ($configs as $pillar => $elements) {
            foreach ($elements as $element) {
                $leaves = [];
                foreach ($element['leaves'] as $leaf) {
                    $id = $leaf['indicator'];
                    $actual = isset($readable[$id]) ? IndicatorPeriodResult::actual($series[$id], $leaf['method'], $version->period_start, $version->period_end, $asOf) : null;
                    $leaves[] = ['indicator' => $id, 'weight' => $leaf['weight'], 'direction' => $leaf['direction'], 'baseline' => $leaf['baseline'], 'target' => $leaf['target'], 'actual' => $actual];
                    $basis[$id] = ['actual' => $actual, 'unit' => $leaf['unit'], 'baseline' => $leaf['baseline'], 'target' => $leaf['target'], 'state' => ! isset($compatible[$id]) ? 'unavailable' : ($actual === null ? 'unknown' : 'recorded')];
                }
                $inputs[$pillar][] = ['weight' => $element['weight'], 'leaves' => $leaves];
            }
        }

        return ['annual_plan_id' => $version->annual_plan_id, 'revision' => $version->revision, 'period_start' => $version->period_start,
            'period_end' => $version->period_end, 'as_of' => $asOf, 'basis' => $basis, 'score' => $this->scorer->score($inputs)];
    }
}
