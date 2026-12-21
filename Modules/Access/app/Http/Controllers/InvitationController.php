<?php

namespace Modules\Access\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Modules\Access\Actions\CreateInvitation;

final class InvitationController
{
    public function store(Request $request, Organization $organization, CreateInvitation $action): RedirectResponse
    {
        Gate::authorize('manageInvitations', $organization);

        $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'role_id' => ['required', 'integer', 'min:1'],
            'expires_days' => ['nullable', 'integer', 'min:1', 'max:30'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $payload = [
            'email' => $request->string('email')->toString(),
            'role_id' => $request->integer('role_id'),
        ];
        if ($request->filled('expires_days')) {
            $payload['expires_days'] = $request->integer('expires_days');
        }
        $result = $action->handle($organization, $actor, $payload);
        $url = route('access.invitations.show', ['token' => $result['plainToken']]);

        Inertia::flash('invitation_link', [
            'email' => $result['invitation']->email,
            'url' => $url,
            'expires_at' => $result['invitation']->expires_at->toISOString(),
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Invitation created. Share the one-time link securely.']);

        return back();
    }
}
