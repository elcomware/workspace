<?php

namespace Modules\Access\Services;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Access\Models\ApprovalRequest;
use Modules\Access\Models\ApprovalStep;

final class AccessContext implements AccessControl
{
    public function __construct(private readonly ResourcePermissionCatalog $resourcePermissions) {}

    public function activeMembership(User $user, Organization $organization): ?Membership
    {
        if (! $user->hasVerifiedEmail()) {
            return null;
        }

        return Membership::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first();
    }

    /** @return array<int, string> */
    public function effectivePermissionCodes(Membership $membership, ?int $unitId = null, ?int $teamId = null): array
    {
        return $this->permissionCodes($membership, $unitId, $teamId, null);
    }

    /** @return list<string> Current hypothetical authority without one selected direct grant. */
    public function codesExcludingIndividualGrant(Membership $membership, int $grantId, ?int $unitId = null, ?int $teamId = null): array
    {
        return $this->permissionCodes($membership, $unitId, $teamId, $grantId);
    }

    /** @return list<string> */
    private function permissionCodes(Membership $membership, ?int $unitId, ?int $teamId, ?int $excludedGrant): array
    {
        if ($membership->status !== 'active') {
            return [];
        }

        $now = now();

        $roleGrants = DB::table('role_assignments')
            ->join('role_permissions', function ($join): void {
                $join->on('role_permissions.role_id', '=', 'role_assignments.role_id')
                    ->on('role_permissions.organization_id', '=', 'role_assignments.organization_id');
            })
            ->join('permissions', function ($join): void {
                $join->on('permissions.id', '=', 'role_permissions.permission_id')
                    ->on('permissions.organization_id', '=', 'role_permissions.organization_id');
            })
            ->where('role_assignments.organization_id', $membership->organization_id)
            ->where('role_assignments.member_id', $membership->id)
            ->where('role_assignments.starts', '<=', $now)
            ->where(function ($query) use ($now): void {
                $query->whereNull('role_assignments.ends')
                    ->orWhere('role_assignments.ends', '>', $now);
            })
            ->select('permissions.code as code');

        $this->roleScope($roleGrants, 'role_assignments', $unitId, $teamId);

        $directGrants = DB::table('member_permission_grants as g')
            ->join('permissions as p', fn ($join) => $join->on('p.organization_id', 'g.organization_id')->on('p.id', 'g.permission_id'))
            ->where('g.organization_id', $membership->organization_id)->where('g.member_id', $membership->id)
            ->when($excludedGrant !== null, fn ($query) => $query->where('g.id', '!=', $excludedGrant))
            ->whereIn('p.code', array_keys($this->resourcePermissions->definitions()))
            ->whereNull('g.revoked_at')->where('g.starts_at', '<=', $now)
            ->where(fn ($query) => $query->whereNull('g.ends_at')->orWhere('g.ends_at', '>', $now))
            ->where(function ($scope) use ($unitId, $teamId, $now): void {
                $scope->where(fn ($global) => $global->whereNull('g.unit_id')->whereNull('g.team_id'));
                if ($unitId !== null) {
                    $scope->orWhere(fn ($unit) => $unit->where('g.unit_id', $unitId)->whereNull('g.team_id'));
                }
                if ($teamId !== null) {
                    $scope->orWhere(function ($team) use ($teamId, $unitId, $now): void {
                        $team->whereNull('g.unit_id')->where('g.team_id', $teamId)
                            ->whereExists(function ($membership) use ($unitId, $now): void {
                                $membership->selectRaw('1')->from('team_members as tm')
                                    ->join('teams as t', fn ($join) => $join->on('t.organization_id', 'tm.organization_id')->on('t.id', 'tm.team_id'))
                                    ->whereColumn('tm.organization_id', 'g.organization_id')->whereColumn('tm.team_id', 'g.team_id')->whereColumn('tm.member_id', 'g.member_id')
                                    ->where('tm.starts', '<', $now->copy()->addDay()->toDateString())
                                    ->where(fn ($window) => $window->whereNull('tm.ends')->orWhere('tm.ends', '>=', $now->toDateString()));
                                if ($unitId !== null) {
                                    $membership->where('t.unit_id', $unitId);
                                }
                            });
                    });
                }
            })->select('p.code as code');

        return array_values($roleGrants->union($directGrants)->orderBy('code')->pluck('code')
            ->map(fn (mixed $code): string => (string) $code)->all());
    }

    /** Apply the same scoped role rule to permission and evidence queries. */
    public function roleScope(Builder $query, string $alias, ?int $unitId, ?int $teamId): Builder
    {
        $today = now()->toDateString();
        $tomorrow = now()->addDay()->toDateString();

        return $query->where(function (Builder $scope) use ($alias, $unitId, $teamId, $today, $tomorrow): void {
            $scope->where(fn (Builder $global) => $global->whereNull($alias.'.unit_id')->whereNull($alias.'.team_id'));
            if ($unitId !== null) {
                $scope->orWhere(fn (Builder $unit) => $unit->where($alias.'.unit_id', $unitId)->whereNull($alias.'.team_id'));
            }
            if ($teamId !== null) {
                $scope->orWhere(fn (Builder $team) => $team->where($alias.'.team_id', $teamId)->whereNull($alias.'.unit_id')
                    ->whereExists(function (Builder $membership) use ($alias, $unitId, $today, $tomorrow): void {
                        $membership->selectRaw('1')->from('team_members as tm')
                            ->join('teams as scope_team', fn ($join) => $join->on('scope_team.id', 'tm.team_id')->on('scope_team.organization_id', 'tm.organization_id'))
                            ->whereColumn('tm.organization_id', $alias.'.organization_id')->whereColumn('tm.team_id', $alias.'.team_id')->whereColumn('tm.member_id', $alias.'.member_id')
                            ->where('tm.starts', '<', $tomorrow)->where(fn (Builder $window) => $window->whereNull('tm.ends')->orWhere('tm.ends', '>=', $today));
                        if ($unitId !== null) {
                            $membership->where('scope_team.unit_id', $unitId);
                        }
                    }));
            }
        });
    }

    public function lockGlobalPermission(Organization $organization, Membership $actor, string $permissionCode): Membership
    {
        return $this->lockPermissionCandidates($organization, $actor, $this->permissionCandidates($permissionCode));
    }

    /** Require the exact grant rather than an inherited operation. */
    public function lockExactGlobalPermission(Organization $organization, Membership $actor, string $permissionCode): Membership
    {
        return $this->lockPermissionCandidates($organization, $actor, [$permissionCode]);
    }

    /** @param list<string> $candidates */
    private function lockPermissionCandidates(Organization $organization, Membership $actor, array $candidates): Membership
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Permission witness requires an open transaction.');
        }
        $user = User::query()->whereKey($actor->user_id)->sharedLock()->first();
        $member = Membership::query()->where('organization_id', $organization->id)
            ->where('user_id', $actor->user_id)->whereKey($actor->id)->sharedLock()->first();
        if ($user === null || ! $user->hasVerifiedEmail() || $member === null || $member->status !== 'active') {
            throw new AuthorizationException;
        }
        $time = now();
        $grant = DB::table('role_assignments as ra')
            ->join('role_permissions as rp', fn ($join) => $join->on('rp.organization_id', 'ra.organization_id')->on('rp.role_id', 'ra.role_id'))
            ->join('permissions as p', fn ($join) => $join->on('p.organization_id', 'rp.organization_id')->on('p.id', 'rp.permission_id'))
            ->where('ra.organization_id', $organization->id)->where('ra.member_id', $member->id)->whereNull('ra.unit_id')->whereNull('ra.team_id')
            ->where('ra.starts', '<=', $time)
            // Exclusive end protects a transaction at the instant of revocation.
            ->where(fn ($query) => $query->whereNull('ra.ends')->orWhere('ra.ends', '>', $time))
            ->whereIn('p.code', $candidates)
            ->orderBy('ra.id')->orderBy('rp.id')
            ->lock(DB::getDriverName() === 'pgsql' ? 'for share of ra, rp, p' : true)
            ->first(['ra.id as assignment_id', 'rp.id as grant_id', 'p.id as permission_id']);
        if ($grant === null) {
            $grant = DB::table('member_permission_grants as g')
                ->join('permissions as p', fn ($join) => $join->on('p.organization_id', 'g.organization_id')->on('p.id', 'g.permission_id'))
                ->where('g.organization_id', $organization->id)->where('g.member_id', $member->id)
                ->whereNull('g.unit_id')->whereNull('g.team_id')->whereNull('g.revoked_at')
                ->where('g.starts_at', '<=', $time)->where(fn ($query) => $query->whereNull('g.ends_at')->orWhere('g.ends_at', '>', $time))
                ->whereIn('p.code', array_intersect($candidates, array_keys($this->resourcePermissions->definitions())))
                ->orderBy('g.id')->lock(DB::getDriverName() === 'pgsql' ? 'for share of g, p' : true)->first(['g.id']);
            if ($grant === null) {
                throw new AuthorizationException;
            }
        }

        return $member;
    }

    public function hasPermission(User $user, Organization $organization, string $permissionCode, ?int $unitId = null, ?int $teamId = null): bool
    {
        $membership = $this->activeMembership($user, $organization);
        if (! $membership) {
            return false;
        }

        $codes = $this->effectivePermissionCodes($membership, $unitId, $teamId);

        return $this->allowsPermissionCodes($codes, $permissionCode);
    }

    /** @param array<int, string> $codes */
    public function allowsPermissionCodes(array $codes, string $permissionCode): bool
    {
        return array_intersect($this->permissionCandidates($permissionCode), $codes) !== [];
    }

    public function resourceCapabilities(array $codes): array
    {
        $grants = array_fill_keys($codes, true);
        $allowed = [];
        foreach ($this->resourcePermissions->concreteRequirements() as $requirement) {
            foreach ($this->resourcePermissions->eligibleGrants($requirement) as $candidate) {
                if (isset($grants[$candidate])) {
                    $allowed[] = $requirement;
                    break;
                }
            }
        }

        return $allowed;
    }

    /**
     * Old module-wide codes remain compatible until their route families migrate.
     * Canonical resource requirements use only the registered same-resource grants.
     *
     * @return list<string>
     */
    private function permissionCandidates(string $code): array
    {
        if (substr_count($code, '.') === 1) {
            return [$code, 'access.manage'];
        }

        return $this->resourcePermissions->eligibleGrants($code);
    }

    public function canDecideApprovalStep(Membership $actor, ApprovalRequest $request, ApprovalStep $step): bool
    {
        return $actor->status === 'active'
            && $actor->organization_id === $request->organization_id
            && $actor->organization_id === $step->organization_id
            && $step->request_id === $request->id
            && $step->approver_id === $actor->id
            && $request->status === 'pending'
            && $step->decision === 'pending'
            && $request->requested_by !== $actor->id;
    }
}
