<?php

namespace Modules\Access\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Access\Actions\ChangeMemberRole;
use Modules\Access\Actions\UpdateMemberProfile;
use Modules\Access\Actions\UpdateMemberStatus;
use Modules\Access\Queries\StaffAccountsDirectory;

final class MemberController
{
    public function index(Request $request, Organization $organization, StaffAccountsDirectory $directory): Response
    {
        Gate::authorize('viewStaffAccounts', $organization);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'in:all,active,invited,suspended'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000'], 'member' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('access/staff-accounts', [
            'organization' => ['slug' => $organization->slug, 'name' => $organization->name],
            'register' => $directory->read($organization, trim((string) ($data['search'] ?? '')), $data['status'] ?? 'all', (int) ($data['page'] ?? 1), isset($data['member']) ? (int) $data['member'] : null, Gate::allows('viewRoleAssignments', $organization), Gate::allows('viewIndividualGrants', $organization)),
        ]);
    }

    public function updateStatus(Request $request, Organization $organization, Membership $membership, UpdateMemberStatus $action): RedirectResponse
    {
        Gate::authorize('manageMembers', $organization);

        $data = $request->validate([
            'status' => ['required', 'in:active,suspended,invited'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $membership, $data['status']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Member status updated.']);

        return back();
    }

    public function updateRole(Request $request, Organization $organization, Membership $membership, ChangeMemberRole $action): RedirectResponse
    {
        Gate::authorize('manageRoles', $organization);
        Gate::authorize('createRoleAssignments', $organization);
        Gate::authorize('revokeRoleAssignments', $organization);

        $data = $request->validate([
            'role_id' => ['required', 'integer', 'min:1'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $membership, (int) $data['role_id']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role updated.']);

        return back();
    }

    public function updateProfile(Request $request, Organization $organization, UpdateMemberProfile $action): RedirectResponse
    {
        Gate::authorize('view', $organization);

        $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'theme' => ['required', 'in:light,dark,system'],
            'notify' => ['nullable', 'array'],
            'notify.approvals' => ['sometimes', 'boolean'],
            'notify.invitations' => ['sometimes', 'boolean'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $payload = [
            'display_name' => $request->string('display_name')->toString(),
            'phone' => $request->filled('phone') ? $request->string('phone')->toString() : null,
            'bio' => $request->filled('bio') ? $request->string('bio')->toString() : null,
            'theme' => $request->string('theme')->toString(),
        ];
        if ($request->has('notify')) {
            $payload['notify'] = [
                'approvals' => $request->boolean('notify.approvals', true),
                'invitations' => $request->boolean('notify.invitations', true),
            ];
        }
        $action->handle($organization, $actor, $payload);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Workspace profile saved.']);

        return back();
    }
}
