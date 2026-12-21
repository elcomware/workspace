<?php

namespace Modules\Access\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Modules\Access\Actions\AdvanceUnitAction;
use Modules\Access\Actions\SaveUnitAction;
use Modules\Access\Models\UnitAction;

/**
 * Business units desk: plan, update and review unit actions. Who may do what
 * is decided per unit and action by UnitDeskRules inside the actions.
 */
final class UnitActionController
{
    public function store(Request $request, Organization $organization, SaveUnitAction $action): RedirectResponse
    {
        Gate::authorize('view', $organization);
        $data = $this->validated($request, true);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $saved = $action->handle($organization, $actor, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => $saved->kind.' · '.$saved->status]);

        return back();
    }

    public function update(Request $request, Organization $organization, UnitAction $unitAction, SaveUnitAction $action): RedirectResponse
    {
        Gate::authorize('view', $organization);
        $data = $this->validated($request, false);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $saved = $action->handle($organization, $actor, $data, $unitAction);

        Inertia::flash('toast', ['type' => 'success', 'message' => $saved->kind.' · '.$saved->status]);

        return back();
    }

    public function advance(Request $request, Organization $organization, UnitAction $unitAction, AdvanceUnitAction $action): RedirectResponse
    {
        Gate::authorize('view', $organization);
        $data = $request->validate([
            'status' => ['required', 'in:For review,Approved,Changes needed,Complete'],
            'note' => ['nullable', 'string', 'max:2500'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $saved = $action->handle($organization, $actor, $unitAction, $data['status'], (string) ($data['note'] ?? ''));

        Inertia::flash('toast', ['type' => 'success', 'message' => $saved->kind.' · '.$saved->status]);

        return back();
    }

    /**
     * @return array{unit_id: int, year: int, indicator_id: int|null, project_id: int|null, title: string, owner_id: int, reviewer_id: int, due_on: string, metric: string, target: float, actual: float, budget: int, note: string, evidence: string|null}
     */
    private function validated(Request $request, bool $creating): array
    {
        $request->validate([
            'unit_id' => [$creating ? 'required' : 'nullable', 'integer', 'min:1'],
            'year' => [$creating ? 'required' : 'nullable', 'integer', 'between:2000,2100'],
            'indicator_id' => ['required', 'integer', 'min:1'],
            'project_id' => ['nullable', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:200'],
            'owner_id' => ['required', 'integer', 'min:1'],
            'reviewer_id' => ['required', 'integer', 'min:1'],
            'due_on' => ['required', 'date_format:Y-m-d'],
            'metric' => ['required', 'string', 'max:200'],
            'target' => ['required', 'numeric', 'min:0', 'max:1000000000000'],
            'actual' => ['required', 'numeric', 'min:0', 'max:1000000000000'],
            'budget' => ['required', 'integer', 'min:0', 'max:1000000000000'],
            'note' => ['required', 'string', 'max:2500'],
            'evidence' => ['nullable', 'string', 'max:2500'],
        ]);

        return [
            'unit_id' => $request->integer('unit_id'),
            'year' => $request->integer('year'),
            'indicator_id' => $request->integer('indicator_id'),
            'project_id' => $request->filled('project_id') ? $request->integer('project_id') : null,
            'title' => $request->string('title')->toString(),
            'owner_id' => $request->integer('owner_id'),
            'reviewer_id' => $request->integer('reviewer_id'),
            'due_on' => $request->string('due_on')->toString(),
            'metric' => $request->string('metric')->toString(),
            'target' => $request->float('target'),
            'actual' => $request->float('actual'),
            'budget' => $request->integer('budget'),
            'note' => $request->string('note')->toString(),
            'evidence' => $request->filled('evidence') ? $request->string('evidence')->toString() : null,
        ];
    }
}
