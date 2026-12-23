<?php

namespace Modules\Strategy\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Models\StrategyReview;
use Modules\Strategy\Services\AuthoritativeIndicatorReadings;
use Modules\Strategy\Services\IndicatorReportingSnapshot;
use Modules\Strategy\Services\KpiCalculator;

final class SaveStrategyReview
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly KpiCalculator $calculator,
        private readonly AuthoritativeIndicatorReadings $readings,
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
            $agenda = $this->buildSuggestedAgenda($organization->id, $plan->id, year: max((int) $plan->starts->format('Y'), min((int) $plan->ends->format('Y'), (int) substr($data['scheduled_on'], 0, 4))));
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
    public function buildSuggestedAgenda(int $organizationId, int $planId, ?IndicatorReportingSnapshot $snapshot = null, ?int $year = null): array
    {
        $items = [];
        $snapshot ??= IndicatorReportingSnapshot::load($organizationId, $this->readings);
        abort_unless($snapshot->organizationId === $organizationId, 403);

        $planObjectives = $snapshot->objectives->filter(static fn (Objective $objective): bool => (int) $objective->getAttribute('plan_id') === $planId);
        $year ??= (int) substr($snapshot->asOf, 0, 4);
        $availableYears = $planObjectives->map(static fn (Objective $objective): int => (int) $objective->getAttribute('plan_year'))->unique()->sort()->values();
        if ($availableYears->isNotEmpty()) {
            $minYear = $availableYears->first();
            $maxYear = $availableYears->last();
            $year = max($minYear, min($maxYear, $year));
        }
        $planObjectives = $planObjectives->filter(static fn (Objective $objective): bool => (int) $objective->getAttribute('plan_year') === $year);
        $objectives = $planObjectives->filter(static fn (Objective $objective): bool => in_array($objective->status, ['at_risk', 'off_track'], true))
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

        $objectiveYears = $planObjectives->mapWithKeys(static fn (Objective $objective): array => [$objective->id => (int) $objective->getAttribute('plan_year')]);
        $indicators = $snapshot->indicators->filter(static fn (Indicator $indicator): bool => $objectiveYears->has($indicator->objective_id));

        foreach ($indicators as $kpi) {
            $year = $objectiveYears->get($kpi->objective_id);
            $latest = $snapshot->actual($kpi, $year.'-01-01', $year.'-12-31');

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

        // Prioritise genuine shortfalls before truncating; independent indicators
        // with identical labels are not duplicates.
        usort($items, static fn (array $a, array $b): int => [$a['status'] === 'off_track' ? 0 : 1, $a['kind'] === 'objective' ? 0 : 1, $a['ref_id']] <=> [$b['status'] === 'off_track' ? 0 : 1, $b['kind'] === 'objective' ? 0 : 1, $b['ref_id']]);

        return array_slice($items, 0, 10);
    }
}
