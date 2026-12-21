<?php

namespace Modules\Access\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Modules\Access\Actions\CreateLocation;

final class LocationController
{
    public function store(Request $request, Organization $organization, CreateLocation $action): RedirectResponse
    {
        Gate::authorize('manageUnits', $organization);

        $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'country' => ['required', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/'],
            'city' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:300'],
            'timezone' => ['required', 'timezone', 'max:64'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'name' => $request->string('name')->toString(),
            'country' => $request->string('country')->toString(),
            'city' => $request->string('city')->toString(),
            'address' => $request->filled('address') ? $request->string('address')->toString() : null,
            'timezone' => $request->string('timezone')->toString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Location added.']);

        return back();
    }
}
