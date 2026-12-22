<?php

namespace Modules\Strategy\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Models\StrategyReview;
use Modules\Strategy\Services\KpiCalculator;

final class SaveStrategyReview
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly KpiCalculator $calculator,
    ) {}

    /**
     * @param  array{
     *     plan_id: int,
     *     title: string,
     *     quarter: string,
     *     scheduled_on: string,
     *     status?: string,
     *     summary?: string|null,
     *     agenda?: list<array<string, mixed>>|null,
     *     decisions?: list<array<string, mixed>>|null,
     *     actions?: list<array<string, mixed>>|null,
     *     generate_agenda?: bool,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, ?StrategyReview $existing, array $data): StrategyReview
    {
        $plan = StrategicPlan::query()->where('organization_id', $organization->id)->findOrFail($data['plan_id']);

        $agenda = $data['agenda'] ?? ($existing !== null ? $existing->agenda : null);
        if ($agenda === null || ! empty($data['generate_agenda'])) {
            $agenda = $this->buildSuggestedAgenda($organization->id, $plan->id);
        }

        $payload = [
            'plan_id' => $plan->id,
            'title' => trim($data['title']),
            'quarter' => trim($data['quarter']),
            'scheduled_on' => $data['scheduled_on'],
            'status' => (string) ($data['status'] ?? ($existing->status ?? 'scheduled')),
            'chair_id' => $existing->chair_id ?? $actor->id,
            'agenda' => $agenda,
            'decisions' => $data['decisions'] ?? ($existing->decisions ?? []),
            'actions' => $data['actions'] ?? ($existing->actions ?? []),
            'summary' => isset($data['summary']) ? trim((string) $data['summary']) ?: null : ($existing->summary ?? null),
        ];

        if ($existing !== null) {
            $existing->update($payload);
            $review = $existing->refresh();
            $event = 'strategy.review.updated';
        } else {
            $review = StrategyReview::create(['organization_id' => $organization->id, ...$payload]);
            $event = 'strategy.review.created';
        }

        $this->audit->record($organization, $actor, $event, 'strategy_review', $review->id, ['quarter' => $review->quarter]);

        return $review;
    }

    /** @return list<array{id: string, kind: string, title: string, status: string, ref_id: int, notes: string}> */
    public function buildSuggestedAgenda(int $organizationId, int $planId): array
    {
        $items = [];

        $rawObjectives = Objective::query()
            ->join('annual_plans as ap', 'ap.id', '=', 'objectives.annual_plan_id')
            ->where('objectives.organization_id', $organizationId)
            ->where('ap.plan_id', $planId)
            ->whereNull('objectives.archived_at')
            ->whereIn('objectives.status', ['at_risk', 'off_track'])
            ->select(['objectives.id', 'objectives.title', 'objectives.status', 'objectives.confidence', 'objectives.perspective_id'])
            ->orderBy('objectives.id')
            ->get();

        $bestObjectives = [];
        foreach ($rawObjectives as $cand) {
            $key = mb_strtolower(trim($cand->title));
            $score = ($cand->perspective_id !== null ? 100000 : 0) + (int) $cand->id;
            if (! isset($bestObjectives[$key]) || $score > $bestObjectives[$key]['score']) {
                $bestObjectives[$key] = ['score' => $score, 'model' => $cand];
            }
        }
        $objectives = collect(array_map(static fn (array $e): Objective => $e['model'], array_values($bestObjectives)))
            ->sortBy(static fn (Objective $o): array => [$o->status === 'off_track' ? 0 : 1, (int) $o->id])
            ->take(6)
            ->values();

        foreach ($objectives as $obj) {
            $items[] = [
                'id' => 'obj-'.$obj->id,
                'kind' => 'objective',
                'title' => $obj->title,
                'status' => $obj->status,
                'ref_id' => (int) $obj->id,
                'notes' => "Review confidence ({$obj->confidence}%) and unblock stalled key results.",
            ];
        }

        $indicators = Indicator::query()
            ->join('objectives as o', 'o.id', '=', 'indicators.objective_id')
            ->join('annual_plans as ap', 'ap.id', '=', 'o.annual_plan_id')
            ->where('indicators.organization_id', $organizationId)
            ->where('ap.plan_id', $planId)
            ->select(['indicators.*'])
            ->selectSub(
                Measurement::query()->select('actual')
                    ->whereColumn('measurements.organization_id', 'indicators.organization_id')
                    ->whereColumn('measurements.indicator_id', 'indicators.id')
                    ->orderByDesc('period_end')->limit(1),
                'latest_actual',
            )
            ->orderBy('indicators.id')
            ->limit(40)
            ->get();

        $seenKpis = [];
        foreach ($indicators as $kpi) {
            $kpiKey = mb_strtolower(trim($kpi->name));
            if (isset($seenKpis[$kpiKey])) {
                continue;
            }
            $seenKpis[$kpiKey] = true;
            $latest = $kpi->getAttribute('latest_actual');

            $eval = $this->calculator->evaluateWithThresholds(
                $kpi->direction,
                (float) $kpi->baseline,
                (float) $kpi->target,
                $latest !== null ? (float) $latest : null,
                $kpi->threshold_green !== null ? (float) $kpi->threshold_green : null,
                $kpi->threshold_amber !== null ? (float) $kpi->threshold_amber : null,
                $kpi->threshold_red !== null ? (float) $kpi->threshold_red : null,
            );

            if (in_array($eval['status'], ['off_track', 'at_risk'], true)) {
                $items[] = [
                    'id' => 'kpi-'.$kpi->id,
                    'kind' => 'kpi',
                    'title' => $kpi->name,
                    'status' => $eval['status'],
                    'ref_id' => (int) $kpi->id,
                    'notes' => 'Actual '.($latest !== null ? (float) $latest : '—').' vs target '.((float) $kpi->target).' '.$kpi->unit.'.',
                ];
            }
        }

        return array_slice($items, 0, 10);
    }
}
