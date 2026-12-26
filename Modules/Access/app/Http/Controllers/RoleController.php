<?php

namespace Modules\Access\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Access\Actions\CreateRole;
use Modules\Access\Actions\StaffRoleAssignments;
use Modules\Access\Actions\SyncRolePermissions;
use Modules\Access\Actions\UpdateCanonicalRolePermissions;
use Modules\Access\Models\Role;
use Modules\Access\Models\RoleAssignment;
use Modules\Access\Queries\RoleDirectory;
use Modules\Access\Services\RolePermissionAuthority;

final class RoleController
{
    public function index(Request $request, Organization $organization, RoleDirectory $directory, RolePermissionAuthority $authority): Response
    {
        Gate::authorize('viewRoles', $organization);
        $data = $request->validate(['role' => ['nullable', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        $canViewAssignments = Gate::allows('viewRoleAssignments', $organization);
        $canUpdateRole = Gate::allows('updateRoles', $organization);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');

        return Inertia::render('access/roles', [
            'organization' => ['slug' => $organization->slug, 'name' => $organization->name],
            'register' => $directory->forOrganization($organization, isset($data['role']) ? (int) $data['role'] : null, trim((string) ($data['search'] ?? '')), (int) ($data['page'] ?? 1), $canViewAssignments, $actor, $canUpdateRole),
            'canUpdateRole' => $canUpdateRole,
            'editableCodes' => $canUpdateRole ? $authority->delegatableCodes($actor) : [],
            'canViewAssignments' => $canViewAssignments,
            'canCreateRole' => Gate::allows('createRoles', $organization),
            'canManageLegacyRoles' => Gate::allows('manageRoles', $organization),
        ]);
    }

    public function store(Request $request, Organization $organization, CreateRole $action): RedirectResponse
    {
        Gate::authorize('createRoles', $organization);

        $request->validate([
            'code' => [
                'required',
                'string',
                'max:60',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique('roles', 'code')->where('organization_id', $organization->id),
            ],
            'title' => ['required', 'string', 'max:120'],
            'directory' => ['sometimes', 'boolean'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $role = $action->handle($organization, $actor, [
            'code' => $request->string('code')->toString(),
            'title' => $request->string('title')->toString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role created.')]);

        if ($request->boolean('directory') && Gate::allows('viewRoles', $organization)) {
            return to_route('access.roles.index', ['organization' => $organization, 'role' => $role->id]);
        }

        return back();
    }

    public function updateCanonicalPermissions(Request $request, Organization $organization, int $role, UpdateCanonicalRolePermissions $action): RedirectResponse
    {
        Gate::authorize('updateRoles', $organization);
        $data = $request->validate(['codes' => ['present', 'array', 'max:100'], 'codes.*' => ['string', 'distinct', 'max:100'], 'expected_revision' => ['required', 'string', 'size:64'], 'reason' => ['required', 'string', 'max:500']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $role, array_values($data['codes']), $data['expected_revision'], $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Permissions updated.')]);

        return to_route('access.roles.index', ['organization' => $organization, 'role' => $role]);
    }

    public function syncPermissions(Request $request, Organization $organization, Role $role, SyncRolePermissions $action): RedirectResponse
    {
        Gate::authorize('manageRoles', $organization);
        Gate::authorize('updateRoles', $organization);

        $data = $request->validate([
            'permission_ids' => ['present', 'array', 'max:1000'],
            'permission_ids.*' => ['integer', 'distinct', 'min:1'],
            'expected_revision' => ['required', 'string', 'size:64'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $role, array_values(array_map('intval', $data['permission_ids'])), $data['expected_revision']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Permissions updated.']);

        return back();
    }

    public function assign(Request $request, Organization $organization, StaffRoleAssignments $action): RedirectResponse
    {
        Gate::authorize('createRoleAssignments', $organization);

        $request->validate([
            'member_id' => ['required', 'integer', 'min:1'],
            'role_id' => ['required', 'integer', 'min:1'],
            'unit_id' => ['nullable', 'integer', 'min:1'],
            'team_id' => ['nullable', 'integer', 'min:1'],
            'starts' => ['nullable', 'date'],
            'ends' => ['nullable', 'date', 'after_or_equal:starts'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->create($organization, $actor, [
            'member_id' => $request->integer('member_id'),
            'role_id' => $request->integer('role_id'),
            'unit_id' => $request->filled('unit_id') ? $request->integer('unit_id') : null,
            'team_id' => $request->filled('team_id') ? $request->integer('team_id') : null,
            'starts' => $request->filled('starts') ? $request->string('starts')->toString() : null,
            'ends' => $request->filled('ends') ? $request->string('ends')->toString() : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role assigned.']);

        return back();
    }

    public function revoke(Request $request, Organization $organization, RoleAssignment $assignment, StaffRoleAssignments $action): RedirectResponse
    {
        Gate::authorize('revokeRoleAssignments', $organization);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->end($organization, $actor, $assignment);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role assignment ended.']);

        return back();
    }
}
