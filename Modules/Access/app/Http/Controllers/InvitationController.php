<?php

namespace Modules\Access\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use App\Support\InvitedIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Modules\Access\Actions\CreateInvitation;
use Modules\Access\Notifications\StaffInvitation;

final class InvitationController
{
    public function store(Request $request, Organization $organization, CreateInvitation $action, InvitedIdentity $identities): RedirectResponse
    {
        Gate::authorize('manageInvitations', $organization);

        $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'role_id' => ['required', 'integer', 'min:1'],
            'expires_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'send' => ['sometimes', 'boolean'],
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
        if ($request->boolean('send')) {
            DB::transaction(function () use ($organization, $actor, $payload, $action, $identities): void {
                $result = $action->handle($organization, $actor, $payload);
                $invite = $result['invitation'];
                $recipient = $identities->resolve($invite->email, $invite->email);
                $recipient->notify((new StaffInvitation($invite->id, $organization->name, $result['plainToken']))->locale(app()->getLocale()));
            });
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation queued.')]);

            return back();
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
