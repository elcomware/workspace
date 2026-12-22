<?php

namespace Modules\Access\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Access\Actions\AcceptInvitation;
use Modules\Access\Models\Invitation;

final class InvitationRedemptionController
{
    public function show(Request $request, string $token): Response
    {
        $invitation = Invitation::query()
            ->where('token_hash', hash('sha256', $token))
            ->with(['organization:id,name,slug', 'role:id,title'])
            ->first();

        $user = $request->user();

        if (! $invitation || Str::lower($user->email) !== Str::lower($invitation->email)) {
            return Inertia::render('access/invitation', [
                'token' => '',
                'status' => 'invalid',
                'invitation' => null,
                'emailMatches' => false,
            ]);
        }

        $status = match (true) {
            $invitation->accepted_at !== null => 'accepted',
            $invitation->expires_at->isPast() => 'expired',
            default => 'valid',
        };

        return Inertia::render('access/invitation', [
            'token' => $token,
            'status' => $status,
            'invitation' => [
                'organization_name' => $invitation->organization->name,
                'role_title' => $invitation->role->title,
                'email' => $invitation->email,
                'expires_at' => $invitation->expires_at->toISOString(),
            ],
            'emailMatches' => true,
        ]);
    }

    public function accept(Request $request, string $token, AcceptInvitation $action): RedirectResponse
    {
        $organization = $action->handle($request->user(), $token);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation accepted. Welcome to :organisation.', ['organisation' => $organization->name])]);

        return to_route('access.index', ['organization' => $organization]);
    }
}
