<?php

namespace Modules\Access\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Modules\Access\Actions\CreateUnit;
use Modules\Access\Actions\UpdateUnit;
use Modules\Access\Models\Unit;

final class UnitController
{
    public function store(Request $request, Organization $organization, CreateUnit $action): RedirectResponse
    {
        Gate::authorize('manageUnits', $organization);

        $request->validate([
            'code' => [
                'required',
                'string',
                'max:24',
                Rule::unique('units', 'code')->where('organization_id', $organization->id),
            ],
            'name' => ['required', 'string', 'max:140'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'location_id' => ['nullable', 'integer', 'min:1'],
            'lead_id' => ['nullable', 'integer', 'min:1'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'code' => $request->string('code')->toString(),
            'name' => $request->string('name')->toString(),
            'parent_id' => $request->filled('parent_id') ? $request->integer('parent_id') : null,
            'location_id' => $request->filled('location_id') ? $request->integer('location_id') : null,
            'lead_id' => $request->filled('lead_id') ? $request->integer('lead_id') : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Business unit created.']);

        return back();
    }

    public function update(Request $request, Organization $organization, Unit $unit, UpdateUnit $action): RedirectResponse
    {
        Gate::authorize('manageUnits', $organization);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:140'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'location_id' => ['nullable', 'integer', 'min:1'],
            'lead_id' => ['nullable', 'integer', 'min:1'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $unit, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Business unit updated.']);

        return back();
    }
}
