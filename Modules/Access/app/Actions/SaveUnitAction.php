<?php

namespace Modules\Access\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Delivery\PortfolioSnapshot;
use App\Contracts\Strategy\AnnualTargets;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Unit;
use Modules\Access\Models\UnitAction;
use Modules\Access\Services\UnitDeskRules;

/**
 * Plans a new unit action, or saves edits to one that is not under review,
 * approved or complete. New actions start "Planned"; saved edits move them
 * "In progress", as in the prototype.
 */
final class SaveUnitAction
{
    public function __construct(
        private readonly UnitDeskRules $rules,
        private readonly AnnualTargets $targets,
        private readonly PortfolioSnapshot $projects,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * @param  array{unit_id: int, year: int, indicator_id: int|null, project_id: int|null, title: string, owner_id: int, reviewer_id: int, due_on: string, metric: string, target: float, actual: float, budget: int, note: string, evidence: string|null}  $data
     */
    public function handle(Organization $organization, Membership $actor, array $data, ?UnitAction $action = null): UnitAction
    {
        if ($action !== null && $action->organization_id !== $organization->id) {
            abort(404);
        }

        $unit = Unit::query()->where('organization_id', $organization->id)->whereKey($action->unit_id ?? $data['unit_id'])->first();
        if ($unit === null) {
            throw ValidationException::withMessages(['unit_id' => 'Choose a business unit of this organisation.']);
        }

        if ($action === null ? ! $this->rules->canCreate($actor, $unit) : ! $this->rules->mayEdit($actor, $action, $unit)) {
            abort(403, 'You cannot plan work for this business unit.');
        }

        if ($action !== null && in_array($action->status, ['For review', 'Approved', 'Complete'], true)) {
            throw ValidationException::withMessages(['status' => 'This action can no longer be edited.']);
        }

        $year = $action->year ?? $data['year'];
        $this->validate($organization, $data, $year);

        $status = $action === null ? 'Planned' : 'In progress';
        $trail = $action === null ? [] : $action->trail;
        array_unshift($trail, ['at' => now()->toISOString(), 'by' => $actor->id, 'status' => $status, 'note' => $data['note']]);

        $values = [
            'indicator_id' => $data['indicator_id'],
            'project_id' => $data['project_id'],
            'title' => trim($data['title']),
            'owner_id' => $data['owner_id'],
            'reviewer_id' => $data['reviewer_id'],
            'due_on' => $data['due_on'],
            'metric' => trim($data['metric']),
            'target' => $data['target'],
            'actual' => $data['actual'],
            'budget' => $data['budget'],
            'note' => $data['note'],
            'evidence' => $data['evidence'],
            'status' => $status,
            'trail' => $trail,
        ];

        if ($action === null) {
            $action = UnitAction::create($values + [
                'organization_id' => $organization->id,
                'unit_id' => $unit->id,
                'year' => $year,
                'kind' => $unit->action_kind ?: 'Unit action',
            ]);
        } else {
            $action->fill($values)->save();
        }

        $this->audit->record($organization, $actor, 'unit_action.saved', 'unit_action', $action->id, [
            'unit_id' => $action->unit_id,
            'status' => $action->status,
            'title' => $action->title,
        ]);

        return $action;
    }

    /** @param array{indicator_id: int|null, project_id: int|null, owner_id: int, reviewer_id: int, due_on: string} $data */
    private function validate(Organization $organization, array $data, int $year): void
    {
        $members = Membership::query()->where('organization_id', $organization->id)->where('status', 'active')
            ->whereKey([$data['owner_id'], $data['reviewer_id']])->count();
        if ($data['owner_id'] === $data['reviewer_id']) {
            throw ValidationException::withMessages(['reviewer_id' => 'Choose a reviewer other than the action owner.']);
        }
        if ($members !== 2) {
            throw ValidationException::withMessages(['owner_id' => 'Owner and reviewer must be active members of this organisation.']);
        }
        if (! str_starts_with($data['due_on'], $year.'-')) {
            throw ValidationException::withMessages(['due_on' => 'The due date must fall in the plan year.']);
        }
        if ($data['indicator_id'] !== null) {
            $target = $this->targets->find($organization->id, $data['indicator_id']);
            if ($target === null || $target->year !== $year) {
                throw ValidationException::withMessages(['indicator_id' => 'Choose an objective of the selected plan year.']);
            }
        }
        if ($data['project_id'] !== null) {
            $known = array_map(static fn ($p): int => $p->id, $this->projects->portfolio($organization->id)->projects);
            if (! in_array($data['project_id'], $known, true)) {
                throw ValidationException::withMessages(['project_id' => 'Choose a project of this organisation.']);
            }
        }
    }
}
