<?php

namespace Modules\Strategy\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\B4wCompanyVersion;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;

/** Company scope is one named strategic plan / calendar year, not a fiscal-year guess. */
final class B4wCompanyPlans
{
    public function __construct(private readonly B4wAnnualPlans $authorization, private readonly B4wCompanyAssessment $assessment, private readonly AuditTrail $audit, private readonly AccessControl $permissionWitness, private readonly B4wCompanyEpoch $epoch) {}

    /** @param array<string,mixed> $configuration
     * @param  array<string,mixed>|null  $presentationPolicy
     * @param  array<array-key,mixed>|null  $reviewPins
     */
    public function record(Organization $org, Membership $actor, int $planId, int $year, ?int $expectedPreviousId, array $configuration, ?array $presentationPolicy = null, ?array $reviewPins = null): int
    {
        $this->authorization->manager($org, $actor);
        if ($year < 1900 || $year > 9999) {
            $this->invalid('Choose a calendar reporting year.');
        }
        if ($reviewPins !== null && $presentationPolicy !== null) {
            $this->invalid('Revise attainment thresholds separately.');
        }
        try {
            $policy = $presentationPolicy === null ? null : B4wFivePointPresentation::policy($presentationPolicy);
        } catch (InvalidArgumentException $error) {
            $this->invalid($error->getMessage());
        }
        $validated = Validator::make(['configuration' => $configuration], [
            'configuration' => ['required', 'array:people,process,purpose', 'required_array_keys:people,process,purpose'],
            'configuration.*' => ['required', 'array', 'list', 'max:100'],
            'configuration.*.*' => ['required', 'array:key,label,weight,leaves'],
            'configuration.*.*.key' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9_-]*$/D', 'distinct:strict'],
            'configuration.*.*.label' => ['required', 'array:en,fr', 'required_array_keys:en,fr'],
            'configuration.*.*.label.*' => ['required', 'string', 'max:120'],
            'configuration.*.*.weight' => ['required', 'integer', 'between:1,1000000'],
            'configuration.*.*.leaves' => ['required', 'array', 'list', 'max:100'],
            'configuration.*.*.leaves.*' => ['required', 'array:indicator,weight,domain,function'],
            'configuration.*.*.leaves.*.indicator' => ['required', 'integer', 'min:1'],
            'configuration.*.*.leaves.*.weight' => ['required', 'integer', 'between:1,1000000'],
            'configuration.*.*.leaves.*.domain' => ['required', 'in:strategic,business,operations'],
            'configuration.*.*.leaves.*.function' => ['required', 'in:governance,direction,management,operations'],
        ])->validate()['configuration'];
        $ids = [];
        foreach ($validated as $elements) {
            foreach ($elements as $element) {
                foreach ($element['leaves'] as $leaf) {
                    $id = (int) $leaf['indicator'];
                    if (isset($ids[$id]) || count($ids) >= 300) {
                        $this->invalid('Choose no more than 300 distinct indicators.');
                    }
                    $ids[$id] = $id;
                }
            }
        }

        if ($reviewPins !== null) {
            $checkedPins = [];
            foreach ($reviewPins as $id => $stamp) {
                if (! is_int($id) || ! isset($ids[$id]) || ! is_string($stamp) || preg_match('/^[a-f0-9]{64}$/D', $stamp) !== 1) {
                    $this->invalid('Review each new indicator before saving.');
                }
                $checkedPins[$id] = $stamp;
            }
            $reviewPins = $checkedPins;
        }

        return DB::transaction(function () use ($org, $actor, $planId, $year, $expectedPreviousId, $validated, $ids, $policy, $reviewPins): int {
            // Same strategy-plan lock for record and publish; a competing change
            // must re-read previous revision and fail the compare-and-swap.
            $this->permissionWitness->lockGlobalPermission($org, $actor, 'strategy.manage');
            $plan = StrategicPlan::query()->where('organization_id', $org->id)->whereKey($planId)->lockForUpdate()->firstOrFail();
            $this->epoch->bump($org->id, $planId, $year);
            $start = $year.'-01-01';
            $end = $year.'-12-31';
            if ($plan->starts->toDateString() > $start || $plan->ends->toDateString() < $end) {
                $this->invalid('Choose a complete year covered by this strategic plan.');
            }
            $prior = DB::table('b4w_company_versions')->where('organization_id', $org->id)->where('plan_id', $planId)->where('year', $year)->orderByDesc('revision')->first();
            if (($prior === null ? null : (int) $prior->id) !== $expectedPreviousId) {
                $this->invalid('The company rules changed. Refresh and try again.');
            }
            $effectivePolicy = $policy;
            $previousPins = [];
            if ($reviewPins !== null && $prior !== null) {
                $previous = B4wCompanyVersion::query()->where('organization_id', $org->id)->where('plan_id', $planId)->where('year', $year)->whereKey((int) $prior->id)->firstOrFail();
                $effectivePolicy = $previous->presentation_policy;
                foreach ($previous->configuration as $elements) {
                    foreach ($elements as $element) {
                        foreach ($element['leaves'] as $pin) {
                            $previousPins[(int) $pin['indicator']] = $pin;
                        }
                    }
                }
            }
            if ($reviewPins === null && $prior !== null && $prior->presentation_policy !== null && $policy === null) {
                $this->invalid('Keep or explicitly revise the annual attainment thresholds.');
            }
            $available = AnnualPlan::query()->where('organization_id', $org->id)->where('plan_id', $planId)->where('year', $year)->orderBy('id')->limit(301)->lockForUpdate()->get(['id'])->keyBy('id');
            if ($available->isEmpty() || $available->count() > 300) {
                $this->invalid('Choose a plan year with no more than 300 annual anchors.');
            }
            $metrics = Indicator::query()->where('organization_id', $org->id)->whereIntegerInRaw('id', array_values($ids))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $objectives = Objective::query()->where('organization_id', $org->id)
                ->whereIntegerInRaw('id', $metrics->pluck('objective_id')->unique()->values()->all())
                ->whereIntegerInRaw('annual_plan_id', $available->keys()->all())->whereNull('archived_at')
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($metrics->count() !== count($ids) || $objectives->count() !== $metrics->pluck('objective_id')->unique()->count()) {
                $this->invalid('Choose indicators from the selected strategic plan and year.');
            }
            $this->verifyHierarchy($org->id, array_values($ids), true);
            $frozen = [];
            $anchors = [];
            $credits = [];
            foreach ($validated as $pillar => $elements) {
                foreach ($elements as $element) {
                    $leaves = [];
                    foreach ($element['leaves'] as $leaf) {
                        $metric = $metrics->get((int) $leaf['indicator']);
                        $objective = $metric === null ? null : $objectives->get($metric->objective_id);
                        if ($metric === null || $objective === null || $objective->pillar !== $pillar) {
                            $this->invalid('Choose an indicator belonging to the same pillar.');
                        }
                        $anchor = $objective->annual_plan_id;
                        $anchors[$anchor] = $anchor;
                        $credits[$metric->id] = ['anchor' => $anchor, 'objective' => $objective->id];
                        $live = ['indicator' => $metric->id, 'label' => $metric->name, 'objective' => $metric->objective_id, 'annual_plan_id' => $anchor,
                            'direction' => $metric->direction, 'unit' => $metric->unit, 'method' => $metric->method, 'baseline' => $metric->baseline, 'target' => $metric->target];
                        $pin = $live;
                        if ($reviewPins !== null) {
                            $previousPin = $previousPins[$metric->id] ?? null;
                            $stamp = $reviewPins[$metric->id] ?? null;
                            if ($stamp !== null) {
                                if (! hash_equals(B4wMeasurementPin::stamp($org->id, $planId, $year, $live), $stamp)) {
                                    $this->invalid('An indicator changed. Review its current setup again.');
                                }
                            } elseif ($previousPin === null) {
                                $this->invalid('Review each new indicator before saving.');
                            } else {
                                if ($previousPin['objective'] !== $live['objective'] || $previousPin['annual_plan_id'] !== $live['annual_plan_id']) {
                                    $this->invalid('An indicator moved. Remove it or review its current setup.');
                                }
                                $pin = $previousPin;
                            }
                        }
                        $leaves[] = array_replace($pin, ['weight' => (int) $leaf['weight'], 'domain' => $leaf['domain'], 'function' => $leaf['function']]);
                    }
                    $frozen[$pillar][] = ['key' => $element['key'], 'label' => $element['label'], 'weight' => (int) $element['weight'], 'leaves' => $leaves];
                }
            }
            if (count($anchors) > 30) {
                $this->invalid('Choose no more than 30 selected annual anchors.');
            }
            try {
                $this->assessment->evaluate($frozen, [], $effectivePolicy);
            } catch (InvalidArgumentException $e) {
                $this->invalid($e->getMessage());
            }
            $manager = $this->permissionWitness->lockGlobalPermission($org, $actor, 'strategy.manage');
            $revision = ($prior === null ? 0 : (int) $prior->revision) + 1;
            $record = B4wCompanyVersion::query()->create([
                'organization_id' => $org->id, 'plan_id' => $planId, 'year' => $year, 'revision' => $revision, 'previous_id' => $expectedPreviousId,
                'recorded_by' => $manager->id, 'configuration' => $frozen,
                'available_anchors' => $available->keys()->all(), 'presentation_policy' => $effectivePolicy]);
            $id = $record->id;
            DB::table('b4w_company_anchors')->insert(array_map(fn (int $anchor): array => ['organization_id' => $org->id, 'plan_id' => $planId, 'year' => $year, 'version_id' => $id, 'annual_plan_id' => $anchor], array_values($anchors)));
            $rows = [];
            foreach ($credits as $metric => $credit) {
                $rows[] = ['organization_id' => $org->id, 'version_id' => $id, 'annual_plan_id' => $credit['anchor'], 'objective_id' => $credit['objective'], 'indicator_id' => $metric];
            }
            foreach (array_chunk($rows, 100) as $chunk) {
                DB::table('b4w_company_metrics')->insert($chunk);
            }
            $this->audit->record($org, $manager, 'strategy.b4w.company_rules_recorded', 'b4w_company_version', $id, ['plan_id' => $planId, 'year' => $year, 'revision' => $revision, 'indicators' => count($credits), 'anchors' => count($anchors)]);

            return $id;
        }, 3);
    }

    /** @param list<int> $ids */
    public function verifyHierarchy(int $organizationId, array $ids, bool $lock = false): void
    {
        if ($ids === [] || count($ids) > 300) {
            $this->invalid('Choose no more than 300 distinct indicators.');
        }
        $slots = implode(',', array_fill(0, count($ids), '?'));
        // Bounded ancestry only: at most 33 rows per selected indicator.
        $sql = "WITH RECURSIVE chain(root,id,parent_id,depth) AS (
            SELECT id,id,parent_indicator_id,0 FROM indicators WHERE organization_id = ? AND id IN ($slots)
            UNION ALL
            SELECT c.root,i.id,i.parent_indicator_id,c.depth + 1 FROM chain c JOIN indicators i ON i.organization_id = ? AND i.id = c.parent_id WHERE c.depth < 32
        ) SELECT root,id,parent_id,depth FROM chain ORDER BY root,depth";
        $bindings = [$organizationId, ...$ids, $organizationId];
        $rows = DB::select($sql, $bindings);
        // Lock existing ancestors and repeat once: a concurrent reparenting
        // must not silently change the ancestry we are about to freeze.
        if ($lock) {
            $ancestorIds = array_values(array_unique(array_map('intval', array_column($rows, 'id'))));
            DB::table('indicators')->where('organization_id', $organizationId)->whereIntegerInRaw('id', $ancestorIds)
                ->orderBy('id')->lockForUpdate()->get(['id']);
            if (DB::select($sql, $bindings) != $rows) {
                $this->invalid('The indicator hierarchy changed. Refresh and try again.');
            }
        }
        $selected = array_fill_keys($ids, true);
        $seen = $tails = [];
        foreach ($rows as $row) {
            $root = (int) $row->root;
            $id = (int) $row->id;
            if (isset($seen[$root][$id]) || ($root !== $id && isset($selected[$id]))) {
                $this->invalid('Choose non-overlapping indicators without parent and child credit.');
            }
            $seen[$root][$id] = true;
            $tails[$root] = $row->parent_id;
        }
        foreach ($ids as $root) {
            if (! isset($seen[$root]) || $tails[$root] !== null) {
                $this->invalid('Choose non-overlapping indicators without parent and child credit.');
            }
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['configuration' => __($message)]);
    }
}
