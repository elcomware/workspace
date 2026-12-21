<?php

namespace Modules\Strategy\Http\Controllers;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Modules\Strategy\Actions\SaveInitiative;
use Modules\Strategy\Models\Initiative;
use Modules\Strategy\Policies\StrategyPolicy;

final class InitiativeController
{
    public function __construct(
        private readonly StrategyPolicy $policy,
        private readonly AuditTrail $audit,
    ) {}

    public function store(Request $request, Organization $organization, SaveInitiative $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $this->policy->manage($user, $organization), 403);
        $action->handle($organization, $this->actor($request), null, $this->validateInitiative($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Initiative created']);

        return back();
    }

    public function update(Request $request, Organization $organization, int $initiative, SaveInitiative $action): RedirectResponse
    {
        $model = Initiative::query()->where('organization_id', $organization->id)->findOrFail($initiative);
        $user = $request->user();
        $actor = $this->actor($request);
        abort_unless($user !== null && $this->policy->updateInitiative($user, $organization, $actor, $model), 403);
        $action->handle($organization, $actor, $model, $this->validateInitiative($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Initiative updated']);

        return back();
    }

    public function destroy(Request $request, Organization $organization, int $initiative): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $this->policy->manage($user, $organization), 403);
        $model = Initiative::query()->where('organization_id', $organization->id)->findOrFail($initiative);
        $id = $model->id;
        $model->delete();
        $this->audit->record($organization, $this->actor($request), 'strategy.initiative.deleted', 'initiative', $id, []);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Initiative removed']);

        return back();
    }

    /**
     * @return array{
     *     plan_id: int|null,
     *     objective_id: int,
     *     project_id: int|null,
     *     title: string,
     *     description: string|null,
     *     owner_id: int,
     *     status: string,
     *     health: string,
     *     budget: float,
     *     spent: float,
     *     starts_on: string|null,
     *     ends_on: string|null,
     *     baseline_start: string|null,
     *     baseline_end: string|null,
     *     progress: int,
     *     value_score: int,
     *     effort_score: int,
     * }
     */
    private function validateInitiative(Request $request): array
    {
        $d = $request->validate([
            'plan_id' => ['nullable', 'integer', 'min:1'],
            'objective_id' => ['required', 'integer', 'min:1'],
            'project_id' => ['nullable', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'owner_id' => ['required', 'integer', 'min:1'],
            'status' => ['required', Rule::in(['proposed', 'active', 'on_hold', 'completed', 'cancelled'])],
            'health' => ['nullable', Rule::in(['on_track', 'at_risk', 'off_track', 'completed'])],
            'budget' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'spent' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date'],
            'baseline_start' => ['nullable', 'date'],
            'baseline_end' => ['nullable', 'date'],
            'progress' => ['nullable', 'integer', 'min:0', 'max:100'],
            'value_score' => ['nullable', 'integer', 'min:1', 'max:5'],
            'effort_score' => ['nullable', 'integer', 'min:1', 'max:5'],
        ]);

        return [
            'plan_id' => isset($d['plan_id']) ? (int) $d['plan_id'] : null,
            'objective_id' => (int) $d['objective_id'],
            'project_id' => isset($d['project_id']) ? (int) $d['project_id'] : null,
            'title' => (string) $d['title'],
            'description' => isset($d['description']) ? (string) $d['description'] : null,
            'owner_id' => (int) $d['owner_id'],
            'status' => (string) $d['status'],
            'health' => isset($d['health']) ? (string) $d['health'] : 'on_track',
            'budget' => isset($d['budget']) ? (float) $d['budget'] : 0.0,
            'spent' => isset($d['spent']) ? (float) $d['spent'] : 0.0,
            'starts_on' => isset($d['starts_on']) ? (string) $d['starts_on'] : null,
            'ends_on' => isset($d['ends_on']) ? (string) $d['ends_on'] : null,
            'baseline_start' => isset($d['baseline_start']) ? (string) $d['baseline_start'] : null,
            'baseline_end' => isset($d['baseline_end']) ? (string) $d['baseline_end'] : null,
            'progress' => isset($d['progress']) ? (int) $d['progress'] : 0,
            'value_score' => isset($d['value_score']) ? (int) $d['value_score'] : 3,
            'effort_score' => isset($d['effort_score']) ? (int) $d['effort_score'] : 3,
        ];
    }

    private function actor(Request $request): Membership
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        return $membership;
    }
}
