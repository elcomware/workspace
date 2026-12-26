<?php

namespace Modules\Access\Queries;

use App\Contracts\Access\ConfigurationApproval;
use App\Contracts\Delivery\PortfolioSnapshot;
use App\Contracts\Strategy\AnnualTarget;
use App\Contracts\Strategy\AnnualTargets;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\FinancialConfigurationReviewLinks;
use Illuminate\Database\Eloquent\Builder;
use Modules\Access\Models\ApprovalRequest;
use Modules\Access\Models\ApprovalStep;
use Modules\Access\Models\AuditEvent;
use Modules\Access\Models\Invitation;
use Modules\Access\Models\Location;
use Modules\Access\Models\MemberProfile;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Access\Models\RoleAssignment;
use Modules\Access\Models\Team;
use Modules\Access\Models\TeamMember;
use Modules\Access\Models\Unit;
use Modules\Access\Models\UnitAction;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\ContactDetails;
use Modules\Access\Services\ResourcePermissionCatalog;
use Modules\Access\Services\RolePermissionAuthority;
use Modules\Access\Services\UnitDeskRules;

final class AccessDashboardData
{
    public function __construct(
        private readonly AccessContext $access,
        private readonly ContactDetails $contact,
        private readonly UnitDeskRules $rules,
        private readonly RolePermissionAuthority $roleAuthority,
        private readonly ResourcePermissionCatalog $resourcePermissions,
        private readonly AnnualTargets $targets,
        private readonly PortfolioSnapshot $projects,
        private readonly FinancialConfigurationReviewLinks $configurationReviews,
    ) {}

    /** @return array<string, mixed> */
    public function forOrganization(User $user, Organization $organization, Membership $membership): array
    {
        $codes = $this->access->effectivePermissionCodes($membership);
        $can = fn (string $perm): bool => in_array($perm, $codes, true) || in_array('access.manage', $codes, true);

        $locations = Location::query()
            ->where('organization_id', $organization->id)
            ->orderBy('name')
            ->get(['id', 'name', 'country', 'city', 'address', 'timezone'])
            ->all();

        $units = Unit::query()
            ->where('organization_id', $organization->id)
            ->orderBy('code')
            ->get(['id', 'parent_id', 'location_id', 'code', 'name', 'lead_id', 'officer_title', 'action_kind', 'charter'])
            ->all();

        $teams = Team::query()
            ->where('organization_id', $organization->id)
            ->with(['members' => function ($query): void {
                $query->select(['id', 'team_id', 'member_id', 'starts', 'ends'])->orderBy('starts', 'desc');
            }])
            ->orderBy('name')
            ->get(['id', 'unit_id', 'name', 'lead_id'])
            ->map(fn (Team $team): array => [
                'id' => $team->id,
                'unit_id' => $team->unit_id,
                'name' => $team->name,
                'lead_id' => $team->lead_id,
                'members' => $team->members->map(fn (TeamMember $tm): array => [
                    'id' => $tm->id,
                    'member_id' => $tm->member_id,
                    'starts' => $tm->starts->toDateString(),
                    'ends' => $tm->ends?->toDateString(),
                ])->all(),
            ])
            ->all();

        $canReadLegacyRoles = $can('roles.manage') || $can('invitations.manage');
        $canReadLegacyAssignments = $can('roles.manage') || $can('members.manage');
        $canReadMemberContacts = $canReadLegacyAssignments || $can('invitations.manage');

        $canEditRoles = $can('roles.manage') && $this->access->allowsPermissionCodes($codes, 'access.roles.update');
        $canReplaceRoles = $can('roles.manage') && $this->access->allowsPermissionCodes($codes, 'access.role_assignments.create') && $this->access->allowsPermissionCodes($codes, 'access.role_assignments.revoke');
        $permissions = $canReadLegacyRoles ? Permission::query()
            ->where('organization_id', $organization->id)
            ->orderBy('code')
            ->get(['id', 'code', 'description'])
            ->map(function (Permission $permission) use ($codes, $canEditRoles): Permission {
                return $permission->setAttribute('can_delegate', $canEditRoles && ($this->resourcePermissions->registeredGrant($permission->code)
                    ? $this->roleAuthority->canDelegate($codes, $permission->code)
                    : $this->roleAuthority->canDelegateLegacy($codes, $permission->code)));
            })
            ->all() : [];

        $ownRoleIds = $canReadLegacyRoles ? RoleAssignment::query()->where('organization_id', $organization->id)->where('member_id', $membership->id)
            ->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>', now()))->pluck('role_id')->all() : [];
        $roles = $canReadLegacyRoles ? Role::query()
            ->where('organization_id', $organization->id)
            ->with('permissions:id,code')
            ->orderBy('title')
            ->get(['id', 'code', 'title'])
            ->map(fn (Role $role): array => [
                'id' => $role->id,
                'code' => $role->code,
                'title' => $role->title,
                'permission_ids' => $role->permissions->pluck('id')->all(),
                'permission_revision' => $this->roleAuthority->revision(array_values($role->permissions->pluck('code')->all())),
                'assignable' => $canReplaceRoles && $this->roleAuthority->canAssign($role->code, array_values($role->permissions->pluck('code')->all()), $codes),
                'editable' => $canEditRoles && $role->code !== 'executive_director' && ! in_array($role->id, $ownRoleIds, true) && ! in_array('access.manage', $role->permissions->pluck('code')->all(), true),
            ])
            ->all() : [];

        $invitePermissionIds = array_map(
            static fn (Permission $permission): int => $permission->id,
            array_filter($permissions, static fn (Permission $permission): bool => in_array($permission->code, $codes, true)),
        );
        $invitableRoleIds = $can('invitations.manage') ? array_column(array_filter(
            $roles,
            static fn (array $role): bool => in_array('access.manage', $codes, true) || array_diff($role['permission_ids'], $invitePermissionIds) === [],
        ), 'id') : [];

        $assignments = $canReadLegacyAssignments ? RoleAssignment::query()
            ->where('organization_id', $organization->id)
            ->with(['role:id,code,title', 'unit:id,code,name', 'team:id,name'])
            ->orderByDesc('id')
            ->get(['id', 'member_id', 'role_id', 'unit_id', 'team_id', 'starts', 'ends'])
            ->map(fn (RoleAssignment $a): array => [
                'id' => $a->id,
                'member_id' => $a->member_id,
                'role_id' => $a->role_id,
                'role_title' => $a->role->title,
                'unit_id' => $a->unit_id,
                'unit_name' => $a->unit?->name,
                'team_id' => $a->team_id,
                'team_name' => $a->team?->name,
                'starts' => $a->starts->toISOString(),
                'ends' => $a->ends?->toISOString(),
                'active' => $a->starts->lte(now()) && ($a->ends === null || $a->ends->gte(now())),
            ])
            ->all() : [];

        $profiles = MemberProfile::query()
            ->where('organization_id', $organization->id)
            ->get(['member_id', 'display_name'])
            ->keyBy('member_id');

        $members = Membership::query()
            ->where('organization_id', $organization->id)
            ->with($canReadMemberContacts ? 'user:id,name,email' : 'user:id,name')
            ->orderBy('id')
            ->get(['id', 'user_id', 'status', 'created_at'])
            ->map(function (Membership $m) use ($profiles, $canReadMemberContacts): array {
                /** @var MemberProfile|null $profile */
                $profile = $profiles->get($m->id);

                return [
                    'id' => $m->id,
                    'user_id' => $m->user_id,
                    'name' => $profile instanceof MemberProfile ? $profile->display_name : $m->user->name,
                    'email' => $canReadMemberContacts ? $m->user->email : '',
                    'status' => $m->status,
                    'joined_at' => $m->created_at?->toISOString(),
                ];
            })
            ->all();

        $invitations = $can('invitations.manage')
            ? Invitation::query()
                ->where('organization_id', $organization->id)
                ->with('role:id,title')
                ->orderByDesc('id')
                ->get(['id', 'email', 'role_id', 'expires_at', 'accepted_at', 'revoked_at', 'created_at'])
                ->map(fn (Invitation $inv): array => [
                    'id' => $inv->id,
                    'email' => $inv->email,
                    'role_title' => $inv->role->title,
                    'expires_at' => $inv->expires_at->toISOString(),
                    'accepted_at' => $inv->accepted_at?->toISOString(),
                    'expired' => $inv->accepted_at === null && ($inv->revoked_at !== null || $inv->expires_at->isPast()),
                ])
                ->all()
            : [];

        // General Access membership and the ability to request or audit a
        // decision do not grant access to the private approval queue.
        $visibleApprovals = ApprovalRequest::query()
            ->where('organization_id', $organization->id)
            ->when(! in_array('access.manage', $codes, true), function (Builder $requests) use ($organization, $membership): void {
                $requests->where(function (Builder $visible) use ($organization, $membership): void {
                    $visible->where('requested_by', $membership->id)
                        ->orWhereHas('steps', fn (Builder $steps) => $steps->where('organization_id', $organization->id)
                            ->where('approver_id', $membership->id));
                });
            })
            ->with(['steps' => fn ($q) => $q->where('organization_id', $organization->id)->orderBy('sequence')])
            ->orderByDesc('id')
            ->limit(50)
            ->get(['id', 'subject', 'requested_by', 'requested_at', 'status', 'protected_purpose']);
        $reviewLinks = $this->configurationReviews->forVisible(
            $organization->id,
            array_values($visibleApprovals->filter(fn (ApprovalRequest $req): bool => $req->protected_purpose === ConfigurationApproval::PURPOSE)
                ->map(fn (ApprovalRequest $req): int => $req->id)->all()),
            $can('finance.manage'),
            $can('payroll.manage'),
        );
        $approvals = $visibleApprovals->map(fn (ApprovalRequest $req): array => [
            'id' => $req->id,
            'subject' => $req->subject,
            'requested_by' => $req->requested_by,
            'requested_at' => $req->requested_at->toISOString(),
            'status' => $req->status,
            'steps' => $req->steps->map(fn (ApprovalStep $step): array => [
                'id' => $step->id,
                'sequence' => $step->sequence,
                'approver_id' => $step->approver_id,
                'decision' => $step->decision,
                'reason' => $step->reason,
                'decided_at' => $step->decided_at?->toISOString(),
                'can_decide' => $req->protected_purpose === null && $this->access->canDecideApprovalStep($membership, $req, $step),
            ])->all(),
        ] + (isset($reviewLinks[$req->id]) ? ['configurationReview' => $reviewLinks[$req->id]] : []))
            ->all();

        $auditEvents = $can('audit.view')
            ? AuditEvent::query()
                ->where('organization_id', $organization->id)
                ->orderByDesc('id')
                ->limit(100)
                ->get(['id', 'actor_id', 'action', 'entity', 'record_id', 'request_id', 'occurred_at', 'changes'])
                ->map(fn (AuditEvent $ev): array => [
                    'id' => $ev->id,
                    'actor_id' => $ev->actor_id,
                    'action' => $ev->action,
                    'entity' => $ev->entity,
                    'record_id' => $ev->record_id,
                    'request_id' => $ev->request_id,
                    'occurred_at' => $ev->occurred_at->toISOString(),
                    'changes' => $ev->changes,
                ])
                ->all()
            : [];

        /** @var MemberProfile|null $myProfile */
        $myProfile = MemberProfile::query()->where('organization_id', $organization->id)->where('member_id', $membership->id)->first(['member_id', 'display_name', 'phone', 'bio', 'theme', 'notify']);

        return [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'currency' => $organization->currency,
            ],
            'myMembershipId' => $membership->id,
            'myProfile' => [
                'display_name' => $myProfile instanceof MemberProfile ? $myProfile->display_name : $user->name,
                'phone' => $myProfile instanceof MemberProfile ? ($myProfile->phone ?? '') : '',
                'bio' => $myProfile instanceof MemberProfile ? ($myProfile->bio ?? '') : '',
                'theme' => $myProfile instanceof MemberProfile ? $myProfile->theme : 'light',
                'notify' => $myProfile instanceof MemberProfile ? $myProfile->notify : ['approvals' => true, 'invitations' => true],
            ],
            'locations' => $locations,
            'units' => $units,
            'teams' => $teams,
            'permissions' => $permissions,
            'roles' => $roles,
            'invitableRoleIds' => $invitableRoleIds,
            'assignments' => $assignments,
            'members' => $members,
            'invitations' => $invitations,
            'approvals' => $approvals,
            'auditEvents' => $auditEvents,
            'contact' => $this->contact->current($organization),
            'memberRoles' => $canReadLegacyAssignments ? $this->memberRoles($organization) : [],
            'unitDesk' => $this->unitDesk($organization, $membership, $units),
            'capabilities' => [
                'manageOrganisation' => $can('access.manage'),
                'manageUnits' => $can('units.manage'),
                'manageTeams' => $can('teams.manage'),
                'manageRoles' => $can('roles.manage'),
                'manageInvitations' => $can('invitations.manage'),
                'manageMembers' => $can('members.manage'),
                'replaceRoles' => $canReplaceRoles,
                'requestApproval' => $can('approvals.request'),
                'viewAudit' => $can('audit.view'),
            ],
        ];
    }

    /**
     * Each member's current organisation-wide role (Settings › Team access).
     *
     * @return array<int, array{role_id: int, role_title: string}>
     */
    private function memberRoles(Organization $organization): array
    {
        $out = [];
        RoleAssignment::query()
            ->where('organization_id', $organization->id)
            ->whereNull('unit_id')->whereNull('team_id')
            ->where('starts', '<=', now())
            ->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>=', now()))
            ->with('role:id,title')
            ->orderBy('starts')
            ->orderBy('id')
            ->get(['id', 'member_id', 'role_id', 'starts'])
            ->each(function (RoleAssignment $a) use (&$out): void {
                $out[$a->member_id] ??= ['role_id' => $a->role_id, 'role_title' => $a->role->title];
            });

        return $out;
    }

    /**
     * Business units desk: unit actions, annual objectives and projects to link,
     * plus what the viewer may do on each unit and action.
     *
     * @param  array<int, Unit>  $units
     * @return array<string, mixed>
     */
    private function unitDesk(Organization $organization, Membership $membership, array $units): array
    {
        $byId = [];
        foreach ($units as $unit) {
            $byId[$unit->id] = $unit;
        }

        $actions = UnitAction::query()
            ->where('organization_id', $organization->id)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (UnitAction $a): bool => isset($byId[$a->unit_id]))
            ->map(fn (UnitAction $a): array => [
                'id' => $a->id,
                'unit_id' => $a->unit_id,
                'year' => $a->year,
                'indicator_id' => $a->indicator_id,
                'project_id' => $a->project_id,
                'kind' => $a->kind,
                'title' => $a->title,
                'owner_id' => $a->owner_id,
                'reviewer_id' => $a->reviewer_id,
                'due_on' => $a->due_on->toDateString(),
                'metric' => $a->metric,
                'target' => (float) $a->target,
                'actual' => (float) $a->actual,
                'budget' => $a->budget,
                'note' => $a->note,
                'evidence' => $a->evidence ?? '',
                'review_note' => $a->review_note ?? '',
                'status' => $a->status,
                'trail' => $a->trail,
                'can_edit' => $this->rules->mayEdit($membership, $a, $byId[$a->unit_id]),
                'can_review' => $this->rules->mayReview($membership, $a),
            ])
            ->values()
            ->all();

        $unitNames = [];
        foreach ($units as $unit) {
            $unitNames[$unit->name] = $unit->id;
        }

        $objectives = array_map(static fn (AnnualTarget $t): array => [
            'id' => $t->indicatorId,
            'unit_id' => $unitNames[$t->unit] ?? null,
            'unit' => $t->unit,
            'year' => $t->year,
            'title' => $t->objective,
            'task' => $t->plan,
            'measure' => $t->measure,
            'target' => $t->target,
            'actual' => $t->actual,
            'symbol' => $t->symbol,
        ], $this->targets->forOrganization($organization->id));

        $projects = [];
        foreach ($this->projects->portfolio($organization->id)->projects as $project) {
            $projects[] = ['id' => $project->id, 'name' => $project->name];
        }

        $officers = [];
        foreach ($units as $unit) {
            if ($unit->lead_id !== null) {
                $officers[$unit->lead_id] = true;
            }
        }
        $active = Membership::query()->where('organization_id', $organization->id)->where('status', 'active')->get(['id', 'organization_id', 'status']);
        foreach ($active as $member) {
            if ($this->rules->director($member)) {
                $officers[$member->id] = true;
            }
        }

        return [
            'actions' => $actions,
            'objectives' => $objectives,
            'projects' => $projects,
            'officers' => array_keys($officers),
            'canCreate' => array_values(array_map(static fn (Unit $u): int => $u->id, array_filter($units, fn (Unit $u): bool => $this->rules->canCreate($membership, $u)))),
            'myUnitId' => collect($units)->first(fn (Unit $u): bool => $u->lead_id === $membership->id)?->id,
        ];
    }
}
