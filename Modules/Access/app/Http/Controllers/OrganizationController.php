<?php

namespace Modules\Access\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Queries\AccessDashboardData;
use Modules\Access\Services\AccessContext;

final class OrganizationController
{
    public function index(Request $request, AccessContext $access): Response
    {
        $user = $request->user();

        $organizations = Organization::query()
            ->whereHas('memberships', fn ($q) => $q->where('user_id', $user->id)->where('status', 'active'))
            ->withCount(['memberships' => fn ($q) => $q->where('status', 'active')])
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'currency'])
            ->map(function (Organization $org) use ($user, $access): array {
                $membership = $access->activeMembership($user, $org);
                $perms = $membership ? $access->effectivePermissionCodes($membership) : [];

                return [
                    'id' => $org->id,
                    'name' => $org->name,
                    'slug' => $org->slug,
                    'currency' => $org->currency,
                    'active_members_count' => $org->memberships_count,
                    'permissions_count' => count($perms),
                ];
            })
            ->all();

        return Inertia::render('access/organizations', [
            'organizations' => $organizations,
            'canCreateOrganization' => config('workspace.web_organization_creation') === true,
        ]);
    }

    public function store(Request $request, BootstrapOrganization $action): RedirectResponse
    {
        abort_unless(config('workspace.web_organization_creation') === true, 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'slug' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9-]+$/', 'unique:organizations,slug'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
        ]);

        $slug = isset($data['slug']) && trim($data['slug']) !== '' ? Str::lower(trim($data['slug'])) : Str::slug($data['name']);
        if ($slug === '' || Organization::query()->where('slug', $slug)->exists()) {
            return back()->withErrors(['slug' => 'Choose a unique URL slug for this organisation.']);
        }

        $organization = $action->handle($request->user(), $data['name'], $slug, $data['currency']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Organisation created.']);

        return to_route('access.index', ['organization' => $organization]);
    }

    public function show(Request $request, Organization $organization, AccessDashboardData $dashboard): Response|RedirectResponse
    {
        Gate::authorize('view', $organization);
        if ($request->query('tab') === 'permissions' && ! Gate::allows('manageRoles', $organization)) {
            Gate::authorize('viewRoles', $organization);

            return to_route('access.roles.index', ['organization' => $organization]);
        }

        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        return Inertia::render('access/index', $dashboard->forOrganization($request->user(), $organization, $membership));
    }
}
