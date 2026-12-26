<?php

namespace Modules\Access\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use App\Support\InvitedIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Access\Actions\CreateInvitation;
use Modules\Access\Actions\RevokeStaffInvitation;
use Modules\Access\Notifications\StaffInvitation;
use Modules\Access\Queries\StaffInvitationDirectory;
use Modules\Access\Services\RolePermissionAuthority;

final class InvitationController
{
    public function index(Request $request, Organization $organization, StaffInvitationDirectory $directory): Response
    {
        Gate::authorize('viewStaffInvitations', $organization);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'state' => ['nullable', 'in:all,pending,accepted,expired,revoked'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000'], 'invitation' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('access/staff-invitations', [
            'organization' => ['slug' => $organization->slug, 'name' => $organization->name],
            'register' => $directory->read($organization, trim((string) ($data['search'] ?? '')), $data['state'] ?? 'all', (int) ($data['page'] ?? 1), isset($data['invitation']) ? (int) $data['invitation'] : null),
            'canRevoke' => Gate::allows('revokeStaffInvitations', $organization),
            'canCreate' => Gate::allows('createStaffInvitations', $organization),
            'canInviteTeam' => Gate::allows('manageTeams', $organization),
        ]);
    }

    public function revoke(Request $request, Organization $organization, int $invitation, RevokeStaffInvitation $action): RedirectResponse
    {
        Gate::authorize('viewStaffInvitations', $organization);
        Gate::authorize('revokeStaffInvitations', $organization);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $invitation, $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation revoked.')]);

        return back();
    }

    public function choices(Request $request, Organization $organization, RolePermissionAuthority $authority): JsonResponse
    {
        Gate::authorize('viewStaffInvitations', $organization);
        Gate::authorize('createStaffInvitations', $organization);
        $data = $request->validate(['kind' => ['required', 'in:role,unit,team'], 'search' => ['nullable', 'string', 'max:100']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');

        $search = trim((string) ($data['search'] ?? ''));
        $kind = $data['kind'];
        if ($kind === 'team') {
            Gate::authorize('manageTeams', $organization);
        }
        $rows = $kind === 'role'
            ? $authority->assignableChoices($organization->id, $actor, $search)
            : DB::table($kind === 'team' ? 'teams' : 'units')->where('organization_id', $organization->id)->when($search !== '', fn ($q) => $q->whereLike('name', '%'.$search.'%'))->orderBy('name')->orderBy('id')->limit(25)->get(['id as value', 'name as label']);

        return response()->json(['choices' => $rows])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Organization $organization, CreateInvitation $action, InvitedIdentity $identities): RedirectResponse
    {
        Gate::authorize('viewStaffInvitations', $organization);
        Gate::authorize('createStaffInvitations', $organization);

        $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'role_id' => ['required', 'integer', 'min:1'],
            'expires_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'send' => ['sometimes', 'boolean'],
            'unit_id' => ['nullable', 'integer', 'min:1'],
            'team_id' => ['nullable', 'integer', 'min:1'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $payload = [
            'email' => $request->string('email')->toString(),
            'role_id' => $request->integer('role_id'),
            'unit_id' => $request->filled('unit_id') ? $request->integer('unit_id') : null,
            'team_id' => $request->filled('team_id') ? $request->integer('team_id') : null,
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
