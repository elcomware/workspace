<?php

namespace Modules\Access\Http\Controllers;

use App\Models\User;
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
            ->matchingToken(hash('sha256', $token))
            ->first();

        $user = $request->user();

        if (! $user instanceof User || ! $user->hasVerifiedEmail() || ! $invitation
            || Str::lower($user->email) !== Str::lower($invitation->email)) {
            return $this->unavailable('invalid');
        }

        $status = match (true) {
            $invitation->accepted_at !== null => 'accepted',
            $invitation->revoked_at !== null => 'revoked',
            $invitation->expires_at->isPast() => 'expired',
            default => 'valid',
        };

        if ($status !== 'valid') {
            return $this->unavailable($status);
        }

        $invitation->loadMissing(['organization:id,name', 'role:id,title', 'unit:id,name', 'team:id,name']);

        return Inertia::render('access/invitation', [
            'token' => $token,
            'status' => 'valid',
            'invitation' => [
                'organization_name' => $invitation->organization->name,
                'role_title' => $invitation->role->title,
                'unit' => $invitation->unit?->name,
                'team' => $invitation->team?->name,
                'email' => $invitation->email,
                'expires_at' => $invitation->expires_at->toISOString(),
            ],
            'emailMatches' => true,
        ]);
    }

    private function unavailable(string $status): Response
    {
        return Inertia::render('access/invitation', [
            'token' => '',
            'status' => $status,
            'invitation' => null,
            'emailMatches' => false,
        ]);
    }

    public function accept(Request $request, string $token, AcceptInvitation $action): RedirectResponse
    {
        $organization = $action->handle($request->user(), $token);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation accepted. Welcome to :organisation.', ['organisation' => $organization->name])]);

        return to_route('access.index', ['organization' => $organization]);
    }
}
