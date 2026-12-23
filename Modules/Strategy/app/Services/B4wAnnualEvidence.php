<?php

namespace Modules\Strategy\Services;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Strategy\Models\B4wPlanVersion;

/** Manager-only as-of preview; not a released score or a historical evidence snapshot. */
final class B4wAnnualEvidence
{
    public function __construct(private readonly B4wAnnualPlans $plans, private readonly B4wEvidenceReadings $readings, private readonly B4wScorer $scorer) {}

    /** @return array<string,mixed> */
    public function preview(Organization $org, Membership $actor, int $versionId): array
    {
        return $this->read($org, $actor, $versionId, false);
    }

    /**
     * Internal evidence for a later reviewed publication. This is a current
     * read, not itself an immutable snapshot or a publication transaction.
     *
     * @return array<string,mixed>
     */
    public function capture(Organization $org, Membership $actor, int $versionId): array
    {
        return $this->read($org, $actor, $versionId, true);
    }

    /** @return array<string,mixed> */
    private function read(Organization $org, Membership $actor, int $versionId, bool $trace): array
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
                        $compatible[$id] = $leaf['method'];
                    }
                }
            }
        }
        $asOf = now()->toDateString();
        $evidence = $this->readings->read($org->id, $compatible, $version->period_start, $version->period_end, $asOf, $trace);
        $inputs = [];
        $basis = [];
        foreach ($configs as $pillar => $elements) {
            foreach ($elements as $element) {
                $leaves = [];
                foreach ($element['leaves'] as $leaf) {
                    $id = $leaf['indicator'];
                    $result = $evidence[$id] ?? ['actual' => null, 'observations' => [], 'windows' => []];
                    $actual = $result['actual'];
                    $leaves[] = ['indicator' => $id, 'weight' => $leaf['weight'], 'direction' => $leaf['direction'], 'baseline' => $leaf['baseline'], 'target' => $leaf['target'], 'actual' => $actual];
                    $basis[$id] = ['actual' => $actual, 'unit' => $leaf['unit'], 'baseline' => $leaf['baseline'], 'target' => $leaf['target'], 'state' => ! isset($compatible[$id]) ? 'unavailable' : ($actual === null ? 'unknown' : 'recorded')];
                    if ($trace) {
                        $basis[$id]['observations'] = $result['observations'];
                        $basis[$id]['windows'] = $result['windows'];
                    }
                }
                $inputs[$pillar][] = ['weight' => $element['weight'], 'leaves' => $leaves];
            }
        }

        $result = ['annual_plan_id' => $version->annual_plan_id, 'revision' => $version->revision, 'period_start' => $version->period_start,
            'period_end' => $version->period_end, 'as_of' => $asOf, 'basis' => $basis, 'score' => $this->scorer->score($inputs)];

        return $trace ? $result + ['version_id' => $version->id, 'inputs' => $inputs] : $result;
    }
}
