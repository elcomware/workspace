<?php

namespace Modules\Strategy\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Delivery\InitiativeProjects;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\Initiative;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;

final class SaveInitiative
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly InitiativeProjects $deliveryProjects,
    ) {}

    /**
     * @param  array{
     *     plan_id?: int|null,
     *     objective_id: int,
     *     project_id?: int|null,
     *     title: string,
     *     description?: string|null,
     *     owner_id: int,
     *     status: string,
     *     health?: string,
     *     budget?: float|int|string,
     *     spent?: float|int|string,
     *     starts_on?: string|null,
     *     ends_on?: string|null,
     *     baseline_start?: string|null,
     *     baseline_end?: string|null,
     *     progress?: int,
     *     value_score?: int,
     *     effort_score?: int,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, ?Initiative $existing, array $data): Initiative
    {
        $objective = Objective::query()->where('organization_id', $organization->id)->findOrFail($data['objective_id']);

        $projectId = ! empty($data['project_id']) ? (int) $data['project_id'] : null;
        if ($projectId !== null) {
            $found = $this->deliveryProjects->byIds($organization->id, [$projectId]);
            if (! isset($found[$projectId])) {
                throw ValidationException::withMessages(['project_id' => 'Choose a Delivery project in this organisation.']);
            }
        }

        $planId = ! empty($data['plan_id']) ? (int) $data['plan_id'] : null;
        if ($planId !== null) {
            StrategicPlan::query()->where('organization_id', $organization->id)->findOrFail($planId);
        } else {
            $planId = $objective->annualPlan->plan_id;
        }

        $payload = [
            'plan_id' => $planId,
            'objective_id' => $objective->id,
            'project_id' => $projectId,
            'title' => trim($data['title']),
            'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
            'owner_id' => $data['owner_id'],
            'status' => $data['status'],
            'health' => $data['health'] ?? 'on_track',
            'budget' => number_format(max(0, (float) ($data['budget'] ?? 0)), 2, '.', ''),
            'spent' => number_format(max(0, (float) ($data['spent'] ?? 0)), 2, '.', ''),
            'starts_on' => $data['starts_on'] ?? null,
            'ends_on' => $data['ends_on'] ?? null,
            'baseline_start' => $data['baseline_start'] ?? ($data['starts_on'] ?? null),
            'baseline_end' => $data['baseline_end'] ?? ($data['ends_on'] ?? null),
            'progress' => max(0, min(100, (int) ($data['progress'] ?? 0))),
            'value_score' => max(1, min(5, (int) ($data['value_score'] ?? 3))),
            'effort_score' => max(1, min(5, (int) ($data['effort_score'] ?? 3))),
        ];

        if ($existing !== null) {
            $existing->update($payload);
            $initiative = $existing->refresh();
            $event = 'strategy.initiative.updated';
        } else {
            $initiative = Initiative::create(['organization_id' => $organization->id, ...$payload]);
            $event = 'strategy.initiative.created';
        }

        $this->audit->record($organization, $actor, $event, 'initiative', $initiative->id, ['title' => $initiative->title]);

        return $initiative;
    }
}
