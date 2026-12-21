<?php

namespace Modules\Access\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Modules\Access\Actions\AssignTeamMember;
use Modules\Access\Actions\CreateTeam;
use Modules\Access\Models\Team;

final class TeamController
{
    public function store(Request $request, Organization $organization, CreateTeam $action): RedirectResponse
    {
        Gate::authorize('manageTeams', $organization);

        $request->validate([
            'unit_id' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:120'],
            'lead_id' => ['nullable', 'integer', 'min:1'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'unit_id' => $request->integer('unit_id'),
            'name' => $request->string('name')->toString(),
            'lead_id' => $request->filled('lead_id') ? $request->integer('lead_id') : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Team created.']);

        return back();
    }

    public function assignMember(Request $request, Organization $organization, Team $team, AssignTeamMember $action): RedirectResponse
    {
        Gate::authorize('manageTeams', $organization);

        $request->validate([
            'member_id' => ['required', 'integer', 'min:1'],
            'starts' => ['required', 'date'],
            'ends' => ['nullable', 'date', 'after_or_equal:starts'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $team, [
            'member_id' => $request->integer('member_id'),
            'starts' => $request->string('starts')->toString(),
            'ends' => $request->filled('ends') ? $request->string('ends')->toString() : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Team member assigned.']);

        return back();
    }
}
