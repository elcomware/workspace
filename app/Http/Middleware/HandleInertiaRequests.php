<?php

namespace App\Http\Middleware;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\MembershipRoles;
use App\Contracts\Access\ReviewScopeDirectory;
use App\Contracts\Communications\InboxSummary;
use App\Contracts\Learning\ClientLearning;
use App\Contracts\Learning\FacilitatorNavigation;
use App\Contracts\People\ReviewStaffDirectory;
use App\Contracts\Portal\ClientLanding;
use App\Contracts\Support\ServiceDesk;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\PeopleDirectory;
use App\Support\PublicCommerce;
use App\Support\PublicSiteSlots;
use App\Support\WorkspaceTranslations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        // HTTP no-store does not prevent the Inertia client from retaining
        // sensitive props in window.history. Encrypt authenticated pages,
        // and invalidate previous keys on a new session or changed actor.
        Inertia::encryptHistory($user !== null);
        $historyActor = $user === null ? 'guest' : 'user:'.$user->getAuthIdentifier();
        if ($request->session()->get('workspace.history_actor') !== $historyActor) {
            Inertia::clearHistory();
            $request->session()->put('workspace.history_actor', $historyActor);
        }
        $locale = App::currentLocale();
        $organizations = [];
        $currentOrganization = null;
        $permissions = [];
        $resourceCapabilities = [];
        $canViewCommunications = false;
        $canViewConversations = false;
        $canViewDocuments = false;
        $canViewSalesOrders = false;
        $canViewSalesPipeline = false;
        $canViewSalesContacts = false;
        $canViewSalesProposals = false;
        $navigationMembership = null;
        $canManageStrategyInNavigation = false;
        $canManagePeopleInNavigation = false;
        $canManageLearningInNavigation = false;
        $canAssignTasksInNavigation = false;
        $canManageControlsInNavigation = false;
        $canViewIndividualGrants = false;
        $canViewRoles = false;
        $canViewStaffAccounts = false;
        $canViewClientAccounts = false;
        $canViewClientInvitations = false;
        $canViewStaffInvitations = false;
        $canViewRoleAssignments = false;
        $canManageTeamAccess = false;
        $canManageEntitiesInNavigation = false;
        $canManageClientSpacesInNavigation = false;
        $canReadFinanceInNavigation = false;
        $canViewProcessHealthInNavigation = false;
        $role = null;
        $unread = 0;

        if ($user) {
            $authorizedOrganizations = Organization::query()
                ->whereHas('memberships', function ($query) use ($user): void {
                    $query->where('user_id', $user->id)
                        ->where('status', 'active');
                })
                ->orderBy('name')
                ->get(['id', 'name', 'slug', 'currency']);
            $organizations = $authorizedOrganizations
                ->map(fn (Organization $org): array => [
                    'id' => $org->id,
                    'name' => $org->name,
                    'slug' => $org->slug,
                    'currency' => $org->currency,
                ])
                ->all();

            $routeOrg = $request->route('organization');
            // My Work is scoped by an authorised query organisation, unlike
            // the unscoped dashboard overview. Match the controller's selection.
            if (! $routeOrg instanceof Organization && $request->routeIs('dashboard') && $request->query('view') === 'mine' && is_string($selected = $request->query('organization'))) {
                $routeOrg = $authorizedOrganizations->firstWhere('slug', $selected);
            }
            if ($routeOrg instanceof Organization) {
                $access = app(AccessControl::class);
                $membership = $access->activeMembership($user, $routeOrg);
                if ($membership) {
                    $navigationMembership = $membership;
                    $currentOrganization = [
                        'id' => $routeOrg->id,
                        'name' => $routeOrg->name,
                        'slug' => $routeOrg->slug,
                        'currency' => $routeOrg->currency,
                    ];
                    $permissions = $access->effectivePermissionCodes($membership);
                    $resourceCapabilities = $access->resourceCapabilities($permissions);
                    $request->attributes->set('workspace.explicit_permission_snapshot', [
                        'organization_id' => $routeOrg->id,
                        'membership_id' => $membership->id,
                        'codes' => $permissions,
                    ]);
                }
            }

            // The sidebar uses the explicit authorised organisation, or the
            // first authorised organisation on pages such as Dashboard.
            // This flag only controls menu visibility; it does not grant access.
            $navigationPermissions = $permissions;
            if ($currentOrganization === null && ($default = $authorizedOrganizations->first()) instanceof Organization) {
                $access = app(AccessControl::class);
                $defaultMembership = $access->activeMembership($user, $default);
                $navigationMembership = $defaultMembership;
                $navigationPermissions = $defaultMembership ? $access->effectivePermissionCodes($defaultMembership) : [];
            }
            $canViewConversations = Route::has('communications.index') && app(AccessControl::class)->allowsPermissionCodes($navigationPermissions, 'communications.conversations.view');
            $canViewCommunications = $canViewConversations || (Route::has('communications.index') && app(AccessControl::class)->allowsPermissionCodes($navigationPermissions, 'communications.mail.view'));
            $canViewDocuments = Route::has('documents.index') && app(AccessControl::class)->allowsPermissionCodes($navigationPermissions, 'documents.entries.view');
            $canViewSalesPipeline = Route::has('sales.index') && app(AccessControl::class)->allowsPermissionCodes($navigationPermissions, 'sales.pipeline.view');
            $canViewSalesContacts = Route::has('sales.index') && app(AccessControl::class)->allowsPermissionCodes($navigationPermissions, 'sales.contacts.view');
            $canViewSalesProposals = Route::has('sales.index') && app(AccessControl::class)->allowsPermissionCodes($navigationPermissions, 'sales.proposals.view');
            $canViewSalesOrders = Route::has('sales.orders.index') && app(AccessControl::class)->allowsPermissionCodes($navigationPermissions, 'sales.orders.view');
            $canManageControlsInNavigation = in_array('access.manage', $navigationPermissions, true);
            $canViewRoleAssignments = Route::has('access.assignments.index') && app(AccessControl::class)->allowsPermissionCodes($navigationPermissions, 'access.role_assignments.view');
            $canViewStaffInvitations = Route::has('access.staff-invitations.index') && app(AccessControl::class)->allowsPermissionCodes($navigationPermissions, 'access.staff_invitations.view');
            $canViewClientInvitations = Route::has('access.client-invitations.index') && app(AccessControl::class)->allowsPermissionCodes($navigationPermissions, 'access.client_invitations.view');
            $canViewClientAccounts = Route::has('access.client-accounts.index') && app(AccessControl::class)->allowsPermissionCodes($navigationPermissions, 'access.client_accounts.view');
            $canViewStaffAccounts = Route::has('access.staff-accounts.index') && app(AccessControl::class)->allowsPermissionCodes($navigationPermissions, 'access.staff_accounts.view');
            $canViewRoles = Route::has('access.roles.index') && app(AccessControl::class)->allowsPermissionCodes($navigationPermissions, 'access.roles.view');
            $canManageTeamAccess = $canManageControlsInNavigation || array_intersect($navigationPermissions, ['roles.manage', 'members.manage', 'invitations.manage']) !== [];
            $canViewIndividualGrants = Route::has('access.grants.index') && app(AccessControl::class)->allowsPermissionCodes($navigationPermissions, 'access.individual_grants.view');
            $canManageLearningInNavigation = Route::has('learning.index') && ($canManageControlsInNavigation || in_array('learning.manage', $navigationPermissions, true));
            $canManageStrategyInNavigation = $canManageControlsInNavigation || in_array('strategy.manage', $navigationPermissions, true);
            $canManageEntitiesInNavigation = $canManageControlsInNavigation || in_array('entities.manage', $navigationPermissions, true);
            $canManageClientSpacesInNavigation = $canManageControlsInNavigation || in_array('portal.manage', $navigationPermissions, true);
            $canReadFinanceInNavigation = $canManageControlsInNavigation || in_array('finance.manage', $navigationPermissions, true);
            $canViewProcessHealthInNavigation = $canManageControlsInNavigation || in_array('operations.manage', $navigationPermissions, true);
            $canManagePeopleInNavigation = in_array('people.manage', $navigationPermissions, true)
                || $canManageControlsInNavigation;
            $canAssignTasksInNavigation = $canManagePeopleInNavigation
                || in_array('delivery.manage', $navigationPermissions, true);

            $roleOrgId = $currentOrganization['id'] ?? ($organizations[0]['id'] ?? null);
            if ($roleOrgId !== null) {
                $role = app(MembershipRoles::class)->primaryRoleTitle($user->id, $roleOrgId);
                $unread = $canViewConversations && $navigationMembership instanceof Membership && $navigationMembership->organization_id === $roleOrgId && $navigationMembership->user_id === $user->id
                    ? app(InboxSummary::class)->unreadCount($navigationMembership, array_values($navigationPermissions)) : 0;
                // Presentation only: allow the same request's dashboard to
                // reuse these two display values, never permission decisions.
                $request->attributes->set('workspace.display_summary', [
                    'user_id' => $user->id,
                    'organization_id' => $roleOrgId,
                    'role' => $role,
                    'unread' => $unread,
                ]);
            }
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => $locale,
            // Static public copy is reused across Inertia navigation, never across locale or file revisions.
            'translations' => Inertia::once(fn () => WorkspaceTranslations::forLocale($locale))
                ->as('workspace-translations:'.$locale.':'.WorkspaceTranslations::version($locale)),
            'auth' => [
                'user' => $user ? [...$user->toArray(), 'avatar' => $user->avatar_path ? route('avatar.show', ['v' => PeopleDirectory::version($user)]) : null] : null,
            ],
            'portalProjectLinks' => fn () => $user instanceof User && $user->hasVerifiedEmail() && $request->is('portal/commerce/*') ? array_map(fn ($project) => ['url' => $project->url, 'name' => $project->name], app(ClientLanding::class)->projects($user->id)) : [],
            'portalCommerceOrdersUrl' => fn () => $user instanceof User && $request->routeIs('portal.client.*') ? PublicCommerce::ordersUrl($user) : null,
            'portalLearningUrl' => fn () => $user instanceof User && $request->is('portal', 'portal/*') && Route::has('portal.learning.index') && app(ClientLearning::class)->available($user) ? route('portal.learning.index', [], false) : null,
            'mediaSlots' => fn (): array => PublicSiteSlots::toProps(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'people' => fn () => $currentOrganization ? PeopleDirectory::for($currentOrganization['id']) : [],
            'workspace' => [
                'organizations' => $organizations,
                'currentOrganization' => $currentOrganization,
                'permissions' => $permissions,
                'capabilities' => $resourceCapabilities,
                'navigation' => [
                    'canManagePeople' => $canManagePeopleInNavigation,
                    'canManageLearning' => $canManageLearningInNavigation,
                    'canFacilitateLearning' => fn (): bool => ! $canManageLearningInNavigation && Route::has('learning.marking.index') && $navigationMembership !== null && app(FacilitatorNavigation::class)->assigned($navigationMembership),
                    'canAssignTasks' => $canAssignTasksInNavigation,
                    'canViewCommunications' => $canViewCommunications,
                    'canViewConversations' => $canViewConversations,
                    'canViewDocuments' => $canViewDocuments,
                    'canViewSalesOrders' => $canViewSalesOrders,
                    'canViewSalesPipeline' => $canViewSalesPipeline,
                    'canViewSalesContacts' => $canViewSalesContacts,
                    'canViewSalesProposals' => $canViewSalesProposals,
                    'canManageControls' => $canManageControlsInNavigation,
                    'canViewIndividualGrants' => $canViewIndividualGrants,
                    'canViewRoles' => $canViewRoles,
                    'canViewStaffAccounts' => $canViewStaffAccounts,
                    'canViewClientAccounts' => $canViewClientAccounts,
                    'canViewClientInvitations' => $canViewClientInvitations,
                    'canViewStaffInvitations' => $canViewStaffInvitations,
                    'canViewRoleAssignments' => $canViewRoleAssignments,
                    'canManageTeamAccess' => $canManageTeamAccess,
                    'canManageEntities' => $canManageEntitiesInNavigation,
                    'canManageClientSpaces' => $canManageClientSpacesInNavigation,
                    'canReadFinance' => $canReadFinanceInNavigation,
                    'canViewProcessHealth' => $canViewProcessHealthInNavigation,
                    // Deferred presentation-only visibility. Scope-based leads
                    // use existing bounded neutral contracts, never a full roster.
                    'canOverseeContributions' => fn (): bool => $canManageStrategyInNavigation || ($navigationMembership !== null && (
                        app(ReviewScopeDirectory::class)->ledIds($navigationMembership->organization_id, $navigationMembership->id, 'unit') !== []
                        || app(ReviewScopeDirectory::class)->ledIds($navigationMembership->organization_id, $navigationMembership->id, 'team') !== []
                        || app(ReviewStaffDirectory::class)->managedEmployeeIds($navigationMembership->organization_id, $navigationMembership->id, now()->toDateString()) !== []
                    )),
                ],
                'role' => $role,
                'unread' => $unread,
                'supportUnread' => isset($membership) && in_array('support.manage', $permissions, true) ? app(ServiceDesk::class)->unread($membership->organization_id, $membership->id) : 0,
            ],
        ];
    }
}
