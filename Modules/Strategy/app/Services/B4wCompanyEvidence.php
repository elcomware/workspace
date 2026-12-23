<?php

namespace Modules\Strategy\Services;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\B4wCompanyVersion;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;

/** Internal current-read assessment; never a publication or historical snapshot by itself. */
final class B4wCompanyEvidence
{
    public function __construct(
        private readonly B4wAnnualPlans $authorization,
        private readonly B4wCompanyPlans $plans,
        private readonly B4wEvidenceReadings $readings,
        private readonly B4wCompanyAssessment $assessment,
    ) {}

    /** @return array<string,mixed> */
    public function capture(Organization $org, Membership $actor, int $versionId): array
    {
        $this->authorization->manager($org, $actor);
        $version = B4wCompanyVersion::query()->where('organization_id', $org->id)->whereKey($versionId)->firstOrFail();
        $plan = StrategicPlan::query()->where('organization_id', $org->id)->whereKey($version->plan_id)->firstOrFail();
        $start = $version->year.'-01-01';
        $end = $version->year.'-12-31';
        $asOf = now()->toDateString();
        $available = AnnualPlan::query()->where('organization_id', $org->id)->where('plan_id', $version->plan_id)->where('year', $version->year)->orderBy('id')->limit(301)->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)->all();
        if (count($available) > 300) {
            $this->invalid('Choose a plan year with no more than 300 annual anchors.');
        }
        $selected = DB::table('b4w_company_anchors')->where('organization_id', $org->id)->where('version_id', $versionId)
            ->where('plan_id', $version->plan_id)->where('year', $version->year)->orderBy('annual_plan_id')->limit(31)->pluck('annual_plan_id')
            ->map(static fn (mixed $id): int => (int) $id)->all();
        if (count($selected) > 30 || $selected === [] || array_diff($selected, $available) !== []) {
            $this->invalid('Review the annual anchor coverage before publishing.');
        }
        $links = DB::table('b4w_company_metrics')->where('organization_id', $org->id)->where('version_id', $versionId)
            ->limit(301)->get(['indicator_id', 'objective_id', 'annual_plan_id'])->keyBy('indicator_id');
        $pins = [];
        foreach ($version->configuration as $pillar => $elements) {
            foreach ($elements as $element) {
                foreach ($element['leaves'] as $leaf) {
                    $id = $leaf['indicator'];
                    $link = $links->get($id);
                    if (isset($pins[$id]) || count($pins) >= 300 || $link === null
                        || (int) $link->objective_id !== $leaf['objective'] || (int) $link->annual_plan_id !== $leaf['annual_plan_id']
                        || ! in_array($leaf['annual_plan_id'], $selected, true)) {
                        throw new LogicException('Recorded company rules must match their metric links.');
                    }
                    $pins[$id] = $leaf + ['pillar' => $pillar];
                }
            }
        }
        if ($links->count() !== count($pins) || $pins === []) {
            throw new LogicException('Recorded company rules must account for all their metric links.');
        }

        $metrics = Indicator::query()->where('organization_id', $org->id)->whereIntegerInRaw('id', array_keys($pins))->get()->keyBy('id');
        $objectives = Objective::query()->where('organization_id', $org->id)->whereIntegerInRaw('annual_plan_id', $selected)
            ->whereIntegerInRaw('id', $metrics->pluck('objective_id')->unique()->values()->all())->whereNull('archived_at')->get()->keyBy('id');
        $hierarchyValid = true;
        try {
            $this->plans->verifyHierarchy($org->id, array_keys($pins));
        } catch (ValidationException) {
            $hierarchyValid = false;
        }
        $calendarCovered = $plan->starts->toDateString() <= $start && $plan->ends->toDateString() >= $end;
        $compatible = [];
        if ($hierarchyValid && $calendarCovered) {
            foreach ($pins as $id => $pin) {
                $metric = $metrics->get($id);
                $objective = $metric === null ? null : $objectives->get($metric->objective_id);
                if ($metric !== null && $objective !== null && $objective->id === $pin['objective']
                    && $objective->annual_plan_id === $pin['annual_plan_id'] && $objective->pillar === $pin['pillar']
                    && $metric->unit === $pin['unit'] && $metric->direction === $pin['direction'] && $metric->method === $pin['method']) {
                    $compatible[$id] = $pin['method'];
                }
            }
        }
        $this->boundSources($org->id, array_keys($compatible), $start, $end);
        $resolved = $this->readings->read($org->id, $compatible, $start, $end, $asOf, true);
        $credits = [];
        foreach ($resolved as $id => $result) {
            $tokens = [];
            foreach ($result['observations'] as $row) {
                $tokens[] = $row['kind'].':'.$row['id'];
                // A cumulative KR or a contribution may not be credited to two
                // indicators merely because its observation revisions differ.
                if ($row['kind'] === 'key_result_checkin') {
                    $tokens[] = 'key_result:'.$row['source_id'];
                } elseif ($row['kind'] === 'contribution_checkin') {
                    $tokens[] = 'contribution:'.$row['source_id'];
                }
            }
            $credits[$id] = ['actual' => $result['actual'], 'provenance' => array_values(array_unique($tokens))];
        }
        $result = $this->assessment->evaluate($version->configuration, $credits, $version->presentation_policy);
        foreach ($pins as $id => $pin) {
            $basis = $result['basis'][$id];
            $detail = $resolved[$id] ?? ['actual' => null, 'observations' => [], 'windows' => []];
            $basis['observations'] = $detail['observations'];
            $basis['windows'] = $detail['windows'];
            if (! isset($compatible[$id])) {
                $basis['state'] = $hierarchyValid && $calendarCovered ? 'unavailable' : 'scope_changed';
            }
            $basis['unit'] = $pin['unit'];
            $basis['baseline'] = $pin['baseline'];
            $basis['target'] = $pin['target'];
            $result['basis'][$id] = $basis;
        }
        $this->authorization->manager($org, $actor);

        return $result + [
            'version_id' => $version->id, 'revision' => $version->revision, 'plan_id' => $version->plan_id, 'year' => $version->year,
            'period_start' => $start, 'period_end' => $end, 'as_of' => $asOf,
            'rules' => $version->configuration, 'hierarchy_valid' => $hierarchyValid, 'calendar_covered' => $calendarCovered,
            'anchor_coverage' => ['selected' => $selected, 'available' => $available, 'recorded_available' => $version->available_anchors,
                'complete' => $calendarCovered && $selected === $available && $available === $version->available_anchors],
        ];
    }

    /** @param list<int> $ids */
    private function boundSources(int $organizationId, array $ids, string $start, string $end): void
    {
        if ($ids === []) {
            return;
        }
        $windows = DB::table('indicator_source_periods')->where('organization_id', $organizationId)->whereIntegerInRaw('indicator_id', $ids)
            ->where('period_start', '<=', $end)->where('period_end', '>=', $start);
        $allocations = DB::table('indicator_source_allocations')->where('organization_id', $organizationId)
            ->whereIn('source_period_id', (clone $windows)->select('id'));
        $manual = DB::table('measurements')->where('organization_id', $organizationId)->whereIntegerInRaw('indicator_id', $ids)
            ->whereBetween('period_end', [$start, $end]);
        if ($windows->count() > 30000 || $allocations->count() > 40000 || $manual->count() > 120000) {
            $this->invalid('The configured evidence is too large for one scorecard. Review its measurement scope.');
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['configuration' => __($message)]);
    }
}
