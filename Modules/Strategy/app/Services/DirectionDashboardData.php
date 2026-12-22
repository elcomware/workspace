<?php

namespace Modules\Strategy\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\MemberDirectory;
use App\Contracts\Access\OrganizationUnits;
use App\Contracts\Calendar\CompanyReportingYears;
use App\Contracts\Delivery\InitiativeProjects;
use App\Contracts\Sales\QuotedWork;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Strategy\Actions\SaveStrategyReview;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Initiative;
use Modules\Strategy\Models\KeyResult;
use Modules\Strategy\Models\KeyResultCheckin;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\ObjectiveLink;
use Modules\Strategy\Models\Stakeholder;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Models\StrategyPerspective;
use Modules\Strategy\Models\StrategyReview;

/**
 * Rich, modular data loader for the Direction workspace:
 * Balanced Scorecard perspectives, Strategy Map cause-effect links, OKRs with
 * check-ins, KPI library & tree with thresholds and 12-month history,
 * Initiative portfolio enriched with Delivery health, Annual plan breakdown,
 * Stakeholders power/interest matrix, Quarterly reviews, and Business units.
 */
final class DirectionDashboardData
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly OrganizationUnits $units,
        private readonly MemberDirectory $members,
        private readonly InitiativeProjects $deliveryProjects,
        private readonly KpiCalculator $calculator,
        private readonly SaveStrategyReview $reviewHelper,
        private readonly PlanningState $planningState,
        private readonly StrategyDashboardData $legacy,
        private readonly CompanyReportingYears $companyYears,
        private readonly QuotedWork $quotes,
    ) {}

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership, ?int $requestedPlanId = null, string $section = 'overview'): array
    {
        $orgId = $organization->id;
        $permissions = $this->access->effectivePermissionCodes($membership);
        $typedState = $this->planningState->load($orgId);
        $unitList = $this->units->forOrganization($orgId);
        $legacyProps = $this->legacy->fromSnapshot($organization, $membership, $typedState, $permissions, $unitList);
        $canManage = in_array('strategy.manage', $permissions, true) || in_array('access.manage', $permissions, true);
        $memberNames = $this->members->displayNames($orgId);
        $today = now()->toDateString();
        $maySeeQuotes = ($legacyProps['moneyAccess'] ?? false) === true;
        $companyWindow = $maySeeQuotes ? $this->companyYears->resolve($orgId, $today) : null;
        $companyQuotedWork = $maySeeQuotes ? [
            'period' => $companyWindow === null ? null : ['start' => $companyWindow->start, 'end' => $companyWindow->end],
            'totals' => $companyWindow === null ? null : $this->quotes->summaryForPeriod($orgId, $companyWindow->start, $companyWindow->end),
            'setupHref' => in_array('access.manage', $permissions, true) ? '/work/'.$organization->slug.'/access/calendars' : null,
        ] : null;

        $planModels = StrategicPlan::query()->where('organization_id', $orgId)->orderByDesc('id')->get();
        $activePlan = $requestedPlanId !== null
            ? ($planModels->firstWhere('id', $requestedPlanId) ?? $planModels->first())
            : $planModels->first();
        $activePlanId = $activePlan?->id;

        $plans = array_values($planModels->map(static function (StrategicPlan $p) use ($today): array {
            $startTs = strtotime($p->starts->toDateString()) ?: 0;
            $endTs = strtotime($p->ends->toDateString()) ?: 0;
            $nowTs = strtotime($today) ?: 0;
            $span = max(1, $endTs - $startTs);
            $elapsed = (int) round(max(0, min(100, (($nowTs - $startTs) / $span) * 100)));

            return [
                'id' => $p->id,
                'name' => $p->name,
                'start' => (int) $p->starts->format('Y'),
                'end' => (int) $p->ends->format('Y'),
                'starts' => $p->starts->toDateString(),
                'ends' => $p->ends->toDateString(),
                'approach' => $p->approach,
                'intent' => $p->purpose,
                'mission' => $p->mission ?? '',
                'vision' => $p->vision ?? '',
                'values' => is_array($p->values) ? $p->values : [],
                'status' => $p->status,
                'elapsedPercent' => $elapsed,
            ];
        })->all());

        $perspectives = [];
        $objectives = [];
        $objectiveLinks = [];
        $kpis = [];
        $annualKpis = [];
        $initiatives = [];
        $reviews = [];
        $recentCheckins = [];
        $suggestedAgenda = [];
        $activeYear = (int) substr($today, 0, 4);
        if ($activePlan !== null) {
            $startY = (int) $activePlan->starts->format('Y');
            $endY = (int) $activePlan->ends->format('Y');
            $activeYear = max($startY, min($endY, $activeYear));
        }

        $unitMap = [];
        foreach ($unitList as $u) {
            $unitMap[$u->id] = $u;
        }

        $deliveryList = $this->deliveryProjects->allForOrganization($orgId);
        $deliveryMap = [];
        foreach ($deliveryList as $dp) {
            $deliveryMap[$dp->id] = [
                'id' => $dp->id,
                'code' => $dp->code,
                'name' => $dp->name,
                'status' => $dp->status,
                'health' => $dp->health,
                'progressPercent' => $dp->progressPercent,
                'starts' => $dp->starts,
                'ends' => $dp->ends,
                'tasksTotal' => $dp->tasksTotal,
                'tasksDone' => $dp->tasksDone,
                'overdueTasks' => $dp->overdueTasks,
                'client' => $dp->client,
            ];
        }

        if ($activePlanId !== null) {
            $perspectiveModels = StrategyPerspective::query()
                ->where('organization_id', $orgId)
                ->where('plan_id', $activePlanId)
                ->orderBy('position')
                ->orderBy('id')
                ->get();

            $allObjectiveModels = Objective::query()
                ->join('annual_plans as ap', 'ap.id', '=', 'objectives.annual_plan_id')
                ->where('objectives.organization_id', $orgId)
                ->where('ap.plan_id', $activePlanId)
                ->whereNull('objectives.archived_at')
                ->orderBy('objectives.id')
                ->get([
                    'objectives.*',
                    'ap.year as plan_year',
                    'ap.unit_id as plan_unit_id',
                    'ap.plan_id as plan_id',
                ]);

            $allObjIds = $allObjectiveModels->pluck('id')->all();
            $krCountsByObj = $allObjIds === [] ? collect() : KeyResult::query()
                ->where('organization_id', $orgId)
                ->whereIn('objective_id', $allObjIds)
                ->selectRaw('objective_id, count(*) as c')
                ->groupBy('objective_id')
                ->pluck('c', 'objective_id');

            // Deduplicate per (goal_key|title, year), preferring rows with perspective_id and the most KRs.
            $bestObjByKeyYear = [];
            foreach ($allObjectiveModels as $cand) {
                $yr = (int) $cand->getAttribute('plan_year');
                $baseKey = $cand->goal_key !== null && $cand->goal_key !== '' ? $cand->goal_key : mb_strtolower(trim($cand->title));
                $dedupeKey = "{$yr}:{$baseKey}";
                $score = ($cand->perspective_id !== null ? 100000 : 0)
                    + ((int) ($krCountsByObj->get($cand->id) ?? 0) * 100)
                    + $cand->id;
                if (! isset($bestObjByKeyYear[$dedupeKey]) || $score > $bestObjByKeyYear[$dedupeKey]['score']) {
                    $bestObjByKeyYear[$dedupeKey] = ['score' => $score, 'model' => $cand];
                }
            }

            $dedupedAllObjectives = collect(array_map(static fn (array $e): Objective => $e['model'], array_values($bestObjByKeyYear)))
                ->sortBy('id')
                ->values();

            // Primary views (Overview, Map, OKRs, KPIs, Initiatives, Units) focus on the active plan year.
            $objectiveModels = $dedupedAllObjectives
                ->filter(static fn (Objective $o): bool => (int) $o->getAttribute('plan_year') === $activeYear)
                ->values();
            if ($objectiveModels->isEmpty()) {
                $objectiveModels = $dedupedAllObjectives;
            }

            $objIds = $objectiveModels->pluck('id')->all();
            $krModels = $objIds === [] ? collect() : KeyResult::query()
                ->where('organization_id', $orgId)
                ->whereIn('objective_id', $objIds)
                ->orderBy('id')
                ->get();
            $krIds = $krModels->pluck('id')->all();

            $checkinModels = $krIds === [] ? collect() : KeyResultCheckin::query()
                ->where('organization_id', $orgId)
                ->whereIn('key_result_id', $krIds)
                ->orderByDesc('observed_on')
                ->orderByDesc('id')
                ->get();
            $checkinsByKr = $checkinModels->groupBy('key_result_id');

            $krByObj = [];
            $krTitles = [];
            $krObjIds = [];
            foreach ($krModels as $kr) {
                $krTitles[$kr->id] = $kr->title;
                $krObjIds[$kr->id] = $kr->objective_id;
                $progress = $this->calculator->keyResultProgress(
                    $kr->direction,
                    (float) $kr->baseline,
                    (float) $kr->target,
                    (float) $kr->current_value,
                    $kr->metric_type,
                );
                $history = array_values(($checkinsByKr->get($kr->id) ?? collect())->map(static fn (KeyResultCheckin $c): array => [
                    'id' => $c->id,
                    'date' => $c->observed_on->toDateString(),
                    'value' => (float) $c->value,
                    'confidence' => (int) $c->confidence,
                    'comment' => $c->comment ?? '',
                    'by' => $memberNames[$c->recorded_by] ?? 'Member',
                    'evidenceAssetId' => $c->evidence_asset_id,
                    'evidenceTitle' => $c->evidence_title,
                ])->all());

                $krByObj[$kr->objective_id][] = [
                    'id' => $kr->id,
                    'objectiveId' => $kr->objective_id,
                    'ownerId' => $kr->owner_id,
                    'ownerName' => $kr->owner_id !== null ? ($memberNames[$kr->owner_id] ?? 'Unassigned') : 'Unassigned',
                    'title' => $kr->title,
                    'metricType' => $kr->metric_type,
                    'unit' => $kr->unit,
                    'baseline' => (float) $kr->baseline,
                    'target' => (float) $kr->target,
                    'currentValue' => (float) $kr->current_value,
                    'direction' => $kr->direction,
                    'method' => $kr->method,
                    'confidence' => (int) $kr->confidence,
                    'weight' => (float) $kr->weight,
                    'dueOn' => $kr->due_on?->toDateString(),
                    'progress' => $progress,
                    'checkins' => $history,
                ];
            }

            foreach ($checkinModels->take(8) as $c) {
                $recentCheckins[] = [
                    'id' => $c->id,
                    'keyResultId' => $c->key_result_id,
                    'objectiveId' => $krObjIds[$c->key_result_id] ?? null,
                    'keyResultTitle' => $krTitles[$c->key_result_id] ?? 'Key result',
                    'date' => $c->observed_on->toDateString(),
                    'value' => (float) $c->value,
                    'confidence' => (int) $c->confidence,
                    'comment' => $c->comment ?? '',
                    'byId' => $c->recorded_by,
                    'by' => $memberNames[$c->recorded_by] ?? 'Member',
                    'evidenceTitle' => $c->evidence_title,
                ];
            }

            $perspMap = $perspectiveModels->keyBy('id');
            foreach ($objectiveModels as $obj) {
                $krs = $krByObj[$obj->id] ?? [];
                $weighted = array_map(static fn (array $kr): array => [
                    'progress' => (float) $kr['progress'],
                    'weight' => (float) $kr['weight'],
                ], $krs);
                $progress = $krs !== [] ? $this->calculator->objectiveProgress($weighted) : 0.0;
                $unitId = (int) $obj->getAttribute('plan_unit_id');
                $persp = $obj->perspective_id !== null ? $perspMap->get($obj->perspective_id) : null;

                $objectives[] = [
                    'id' => $obj->id,
                    'goalKey' => $obj->goal_key,
                    'planId' => $activePlanId,
                    'year' => (int) $obj->getAttribute('plan_year'),
                    'parentId' => $obj->parent_id,
                    'perspectiveId' => $obj->perspective_id,
                    'perspectiveCode' => $persp !== null ? $persp->code : strtolower($obj->pillar),
                    'perspectiveName' => $persp !== null ? $persp->name : ucfirst($obj->pillar),
                    'perspectiveColor' => $persp !== null ? $persp->color_token : '--chart-1',
                    'unitId' => $unitId,
                    'unitName' => $unitMap[$unitId]->name ?? 'Unassigned',
                    'ownerId' => $obj->owner_id,
                    'ownerName' => $memberNames[$obj->owner_id] ?? 'Member',
                    'title' => $obj->title,
                    'description' => $obj->description ?? '',
                    'period' => $obj->period ?: 'FY'.$obj->getAttribute('plan_year'),
                    'level' => $obj->level ?: 'company',
                    'teamName' => $obj->team_name ?? '',
                    'confidence' => (int) $obj->confidence,
                    'status' => $obj->status ?: 'on_track',
                    'dueOn' => $obj->due_on->toDateString(),
                    'weight' => (float) $obj->weight,
                    'progress' => $progress,
                    'keyResults' => $krs,
                ];
            }

            foreach ($perspectiveModels as $pm) {
                $pObjs = array_values(array_filter($objectives, static fn (array $o): bool => $o['perspectiveId'] === $pm->id));
                $avg = $pObjs !== [] ? round(array_sum(array_column($pObjs, 'progress')) / count($pObjs), 1) : 0.0;
                $perspectives[] = [
                    'id' => $pm->id,
                    'planId' => $pm->plan_id,
                    'code' => $pm->code,
                    'name' => $pm->name,
                    'description' => $pm->description ?? '',
                    'position' => $pm->position,
                    'colorToken' => $pm->color_token,
                    'objectiveCount' => count($pObjs),
                    'averageProgress' => $avg,
                ];
            }

            $objectiveLinks = array_values(ObjectiveLink::query()
                ->where('organization_id', $orgId)
                ->where('plan_id', $activePlanId)
                ->whereIn('from_objective_id', $objIds === [] ? [0] : $objIds)
                ->whereIn('to_objective_id', $objIds === [] ? [0] : $objIds)
                ->orderBy('id')
                ->get()
                ->map(static fn (ObjectiveLink $l): array => [
                    'id' => $l->id,
                    'fromId' => $l->from_objective_id,
                    'toId' => $l->to_objective_id,
                    'label' => $l->label ?? '',
                ])->all());

            $dedupedAllObjIds = $dedupedAllObjectives->pluck('id')->all();
            $allIndModels = $dedupedAllObjIds === [] ? collect() : Indicator::query()
                ->where('organization_id', $orgId)
                ->whereIn('objective_id', $dedupedAllObjIds)
                ->orderBy('id')
                ->get();
            $indIds = $allIndModels->pluck('id')->all();
            $measModels = $indIds === [] ? collect() : Measurement::query()
                ->where('organization_id', $orgId)
                ->whereIn('indicator_id', $indIds)
                ->orderBy('period_end')
                ->orderBy('id')
                ->get()
                ->groupBy('indicator_id');

            $allObjLookup = [];
            foreach ($dedupedAllObjectives as $ao) {
                $aoUnitId = (int) $ao->getAttribute('plan_unit_id');
                $allObjLookup[$ao->id] = [
                    'title' => $ao->title,
                    'unitId' => $aoUnitId,
                    'unitName' => $unitMap[$aoUnitId]->name ?? 'Unassigned',
                    'year' => (int) $ao->getAttribute('plan_year'),
                    'ownerName' => $memberNames[$ao->owner_id] ?? 'Unassigned',
                ];
            }

            $objLookup = [];
            foreach ($objectives as $o) {
                $objLookup[$o['id']] = $o;
            }

            foreach ($allIndModels as $ind) {
                $series = ($measModels->get($ind->id) ?? collect())->values();
                $last = $series->last();
                $actual = $last instanceof Measurement ? (float) $last->actual : null;
                $eval = $this->calculator->evaluateWithThresholds(
                    $ind->direction,
                    (float) $ind->baseline,
                    (float) $ind->target,
                    $actual,
                    $ind->threshold_green !== null ? (float) $ind->threshold_green : null,
                    $ind->threshold_amber !== null ? (float) $ind->threshold_amber : null,
                    $ind->threshold_red !== null ? (float) $ind->threshold_red : null,
                );

                // Compute quarterly actuals for the annual plan view.
                $quarterlyActuals = ['Q1' => null, 'Q2' => null, 'Q3' => null, 'Q4' => null];
                $byQ = ['Q1' => [], 'Q2' => [], 'Q3' => [], 'Q4' => []];
                $objMeta = $allObjLookup[$ind->objective_id] ?? null;
                $objYear = $objMeta !== null ? (int) $objMeta['year'] : $activeYear;
                foreach ($series as $m) {
                    if ((int) $m->period_end->format('Y') !== $objYear) {
                        continue;
                    }
                    $q = 'Q'.(int) ceil(((int) $m->period_end->format('n')) / 3);
                    $byQ[$q][] = (float) $m->actual;
                }
                foreach ($byQ as $qKey => $vals) {
                    $quarterlyActuals[$qKey] = PlanningState::reduce($ind->method, $vals);
                }

                $kpiItem = [
                    'id' => $ind->id,
                    'objectiveId' => $ind->objective_id,
                    'objectiveTitle' => $objMeta['title'] ?? 'Objective',
                    'unitId' => $objMeta['unitId'] ?? null,
                    'unitName' => $objMeta['unitName'] ?? 'Unassigned',
                    'year' => $objYear,
                    'parentIndicatorId' => $ind->parent_indicator_id,
                    'ownerId' => $ind->owner_id,
                    'ownerName' => $ind->owner_id !== null ? ($memberNames[$ind->owner_id] ?? 'Unassigned') : ($objMeta['ownerName'] ?? 'Unassigned'),
                    'name' => $ind->name,
                    'definition' => $ind->definition ?? '',
                    'formula' => $ind->formula ?? '',
                    'unit' => $ind->unit,
                    'cadence' => $ind->cadence,
                    'direction' => $ind->direction,
                    'method' => $ind->method,
                    'baseline' => (float) $ind->baseline,
                    'target' => (float) $ind->target,
                    'actual' => $actual,
                    'gap' => $eval['gap'],
                    'attainment' => $eval['attainment'],
                    'status' => $eval['status'],
                    'thresholdGreen' => $ind->threshold_green !== null ? (float) $ind->threshold_green : null,
                    'thresholdAmber' => $ind->threshold_amber !== null ? (float) $ind->threshold_amber : null,
                    'thresholdRed' => $ind->threshold_red !== null ? (float) $ind->threshold_red : null,
                    'quarterlyTargets' => is_array($ind->quarterly_targets) ? $ind->quarterly_targets : null,
                    'quarterlyActuals' => $quarterlyActuals,
                    'measurements' => array_values($series->map(static fn (Measurement $m): array => [
                        'id' => $m->id,
                        'date' => $m->period_end->toDateString(),
                        'value' => (float) $m->actual,
                        'note' => $m->note ?? '',
                        'by' => $memberNames[$m->recorded_by] ?? 'Member',
                    ])->all()),
                ];

                $annualKpis[] = $kpiItem;
                if (isset($objLookup[$ind->objective_id])) {
                    $kpis[] = $kpiItem;
                }
            }

            $initModels = Initiative::query()
                ->where('organization_id', $orgId)
                ->where(static function ($q) use ($activePlanId, $objIds): void {
                    $q->where('plan_id', $activePlanId);
                    if ($objIds !== []) {
                        $q->orWhereIn('objective_id', $objIds);
                    }
                })
                ->orderBy('id')
                ->get();

            foreach ($initModels as $init) {
                $objMeta = $objLookup[$init->objective_id] ?? null;
                $projectHealth = $init->project_id !== null ? ($deliveryMap[$init->project_id] ?? null) : null;
                $initiatives[] = [
                    'id' => $init->id,
                    'planId' => $init->plan_id ?? $activePlanId,
                    'objectiveId' => $init->objective_id,
                    'objectiveTitle' => $objMeta['title'] ?? 'Objective',
                    'projectId' => $init->project_id,
                    'projectHealth' => $projectHealth,
                    'title' => $init->title,
                    'description' => $init->description ?? '',
                    'ownerId' => $init->owner_id,
                    'ownerName' => $memberNames[$init->owner_id] ?? 'Member',
                    'status' => $init->status,
                    'health' => $projectHealth['health'] ?? $init->health,
                    'budget' => (float) $init->budget,
                    'spent' => (float) $init->spent,
                    'startsOn' => $init->starts_on?->toDateString(),
                    'endsOn' => $init->ends_on?->toDateString(),
                    'baselineStart' => $init->baseline_start?->toDateString(),
                    'baselineEnd' => $init->baseline_end?->toDateString(),
                    'progress' => $projectHealth !== null ? $projectHealth['progressPercent'] : (int) $init->progress,
                    'valueScore' => (int) $init->value_score,
                    'effortScore' => (int) $init->effort_score,
                ];
            }

            $reviews = array_values(StrategyReview::query()
                ->where('organization_id', $orgId)
                ->where('plan_id', $activePlanId)
                ->orderByDesc('scheduled_on')
                ->get()
                ->map(static fn (StrategyReview $r): array => [
                    'id' => $r->id,
                    'planId' => $r->plan_id,
                    'title' => $r->title,
                    'quarter' => $r->quarter,
                    'scheduledOn' => $r->scheduled_on->toDateString(),
                    'status' => $r->status,
                    'chairId' => $r->chair_id,
                    'chairName' => $r->chair_id !== null ? ($memberNames[$r->chair_id] ?? 'Member') : 'Executive lead',
                    'agenda' => is_array($r->agenda) ? $r->agenda : [],
                    'decisions' => is_array($r->decisions) ? $r->decisions : [],
                    'actions' => is_array($r->actions) ? $r->actions : [],
                    'exportedDocumentId' => $r->exported_document_id,
                    'summary' => $r->summary ?? '',
                ])->all());

            $suggestedAgenda = $this->reviewHelper->buildSuggestedAgenda($orgId, $activePlanId);
        }

        // Enrich stakeholder profiles with power/interest coordinates, commitments & last reading.
        $legacyBook = $typedState['stakeholders'];
        $legacyGoals = $typedState['goals'];
        $legacyGoalMap = [];
        foreach ($legacyGoals as $lg) {
            $legacyGoalMap[$lg['id']] = $lg;
        }
        $currentYear = (int) substr($today, 0, 4);
        $readingsByStake = [];
        foreach ($legacyBook['readings'] as $lr) {
            $readingsByStake[$lr['stakeId']][] = $lr;
        }
        $updatesByGoal = [];
        foreach ($typedState['updates'] as $lu) {
            $updatesByGoal[$lu['goalId']][] = $lu;
        }

        $stakesByGroup = [];
        foreach ($legacyBook['stakes'] as $st) {
            $goal = $legacyGoalMap[$st['goalId']] ?? null;
            $status = PlanningState::stakeStatus($typedState, $st, $currentYear);
            $source = $st['source'];
            $measure = $source === 'Direct' ? $st['measure'] : ($goal['measure'] ?? $st['measure']);
            $symbol = $source === 'Direct' ? $st['symbol'] : ($goal['symbol'] ?? $st['symbol']);
            $target = null;
            foreach ($st['targets'] as $t) {
                if ($t['year'] === $currentYear) {
                    $target = $t['value'];
                }
            }
            $rawReadings = $source === 'Direct'
                ? ($readingsByStake[$st['id']] ?? [])
                : ($updatesByGoal[$st['goalId']] ?? []);
            usort($rawReadings, static fn (array $a, array $b): int => strcmp($b['date'], $a['date']) ?: ($b['id'] <=> $a['id']));
            $formatted = array_map(static fn (array $r): array => [
                'id' => $r['id'],
                'date' => $r['date'],
                'value' => (float) $r['value'],
                'note' => $r['note'],
                'by' => $memberNames[$r['by']] ?? 'Member',
            ], array_slice($rawReadings, 0, 5));

            $stakesByGroup[$st['groupId']][] = [
                'id' => $st['id'],
                'title' => $st['title'],
                'goalTitle' => $goal['title'] ?? 'Objective',
                'source' => $source,
                'measure' => $measure,
                'symbol' => $symbol,
                'target' => $target,
                'status' => $status,
                'lastReading' => $formatted[0] ?? null,
                'readings' => $formatted,
            ];
        }

        $stakeholderProfiles = array_values(Stakeholder::query()
            ->where('organization_id', $orgId)
            ->whereNull('archived_at')
            ->orderBy('name')
            ->get()
            ->map(static function (Stakeholder $s) use ($memberNames, $stakesByGroup): array {
                $groupStakes = $stakesByGroup[$s->id] ?? [];
                $met = 0;
                $shortfall = 0;
                $latest = null;
                foreach ($groupStakes as $gs) {
                    if ($gs['status'] === 'Met') {
                        $met++;
                    } elseif ($gs['status'] === 'Shortfall') {
                        $shortfall++;
                    }
                    $lr = $gs['lastReading'];
                    if ($lr !== null && ($latest === null || strcmp($lr['date'], $latest['date']) > 0)) {
                        $latest = [
                            'date' => $lr['date'],
                            'value' => $lr['value'],
                            'symbol' => $gs['symbol'],
                            'note' => $lr['note'],
                            'status' => $gs['status'],
                        ];
                    }
                }

                return [
                    'id' => $s->id,
                    'name' => $s->name,
                    'kind' => $s->kind,
                    'power' => (int) ($s->power ?: 3),
                    'interestLevel' => (int) ($s->interest_level ?: 3),
                    'engagementStrategy' => $s->engagement_strategy ?? '',
                    'ownerId' => $s->owner_id,
                    'ownerName' => $s->owner_id !== null ? ($memberNames[$s->owner_id] ?? 'Unassigned') : 'Unassigned',
                    'notes' => $s->notes ?? '',
                    'metCount' => $met,
                    'shortfallCount' => $shortfall,
                    'lastReading' => $latest,
                    'stakes' => $groupStakes,
                ];
            })->all());

        // Decisions needed this week (surfaces directly on Overview with 1-click links to record panels).
        $decisionsNeeded = [];
        foreach ($objectives as $obj) {
            if ($obj['status'] === 'off_track') {
                $decisionsNeeded[] = [
                    'id' => 'dec-obj-'.$obj['id'],
                    'kind' => 'Objective recovery',
                    'title' => $obj['title'],
                    'reason' => ['type' => 'objective', 'progress' => $obj['progress'], 'confidence' => $obj['confidence']],
                    'status' => 'off_track',
                    'section' => 'okrs',
                    'recordId' => $obj['id'],
                ];
            }
        }
        foreach ($initiatives as $init) {
            if ($init['health'] === 'off_track' || $init['status'] === 'on_hold') {
                $decisionsNeeded[] = [
                    'id' => 'dec-init-'.$init['id'],
                    'kind' => 'Initiative decision',
                    'title' => $init['title'],
                    'reason' => $init['status'] === 'on_hold'
                        ? ['type' => 'paused']
                        : ['type' => 'behind', 'progress' => $init['progress']],
                    'status' => $init['health'],
                    'section' => 'initiatives',
                    'recordId' => $init['id'],
                ];
            }
        }
        foreach ($reviews as $rev) {
            if ($rev['status'] !== 'completed') {
                $decisionsNeeded[] = [
                    'id' => 'dec-rev-'.$rev['id'],
                    'kind' => 'Quarterly review',
                    'title' => $rev['title'],
                    'reason' => ['type' => 'agenda', 'count' => count($rev['agenda'])],
                    'scheduledOn' => $rev['scheduledOn'],
                    'status' => $rev['status'],
                    'section' => 'reviews',
                    'recordId' => $rev['id'],
                ];
            }
        }

        // Business unit tree with linked objectives & KPIs count and attainment.
        $unitTree = [];
        foreach ($unitList as $u) {
            $uObjs = array_values(array_filter($objectives, static fn (array $o): bool => $o['unitId'] === $u->id));
            $uKpis = array_values(array_filter($kpis, static fn (array $k): bool => $k['unitId'] === $u->id));
            $avgObj = $uObjs !== [] ? round(array_sum(array_column($uObjs, 'progress')) / count($uObjs), 1) : null;
            $unitTree[] = [
                'id' => $u->id,
                'parentId' => $u->parentId,
                'code' => $u->code,
                'name' => $u->name,
                'leadMemberId' => $u->leadMemberId,
                'leadName' => $u->leadName,
                'officerTitle' => $u->officerTitle,
                'charter' => $u->charter,
                'teams' => $u->teams,
                'objectiveCount' => count($uObjs),
                'kpiCount' => count($uKpis),
                'averageProgress' => $avgObj,
                'objectives' => array_map(static fn (array $o): array => [
                    'id' => $o['id'],
                    'title' => $o['title'],
                    'status' => $o['status'],
                    'progress' => $o['progress'],
                ], $uObjs),
                'kpis' => array_map(static fn (array $k): array => [
                    'id' => $k['id'],
                    'name' => $k['name'],
                    'status' => $k['status'],
                    'actual' => $k['actual'],
                    'target' => $k['target'],
                    'unit' => $k['unit'],
                ], $uKpis),
            ];
        }

        // Preserve role titles via legacy members list.
        $members = $legacyProps['members'];

        return [
            ...$legacyProps,
            'direction' => [
                'activePlanId' => $activePlanId,
                'companyQuotedWork' => $companyQuotedWork,
                'activeYear' => $activeYear,
                'activeSection' => $section,
                'canManage' => $canManage,
                'me' => $membership->id,
                'today' => $today,
                'currency' => $organization->currency,
                'plans' => $plans,
                'perspectives' => $perspectives,
                'objectives' => $objectives,
                'objectiveLinks' => $objectiveLinks,
                'kpis' => $kpis,
                'annualKpis' => $annualKpis,
                'initiatives' => $initiatives,
                'stakeholderProfiles' => $stakeholderProfiles,
                'decisionsNeeded' => array_slice($decisionsNeeded, 0, 6),
                'reviews' => $reviews,
                'suggestedAgenda' => $suggestedAgenda,
                'recentCheckins' => $recentCheckins,
                'unitTree' => $unitTree,
                'deliveryProjects' => array_values($deliveryMap),
                'members' => $members,
            ],
        ];
    }
}
