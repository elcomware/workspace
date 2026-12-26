<?php

namespace Modules\Access\Services;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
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
    public function effectivePermissionCodes(Membership $membership, ?int $unitId = null): array
    {
        if ($membership->status !== 'active') {
            return [];
        }

        $now = now();

        return DB::table('role_assignments')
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
            ->where(function ($query) use ($unitId): void {
                $query->whereNull('role_assignments.unit_id');
                if ($unitId !== null) {
                    $query->orWhere('role_assignments.unit_id', $unitId);
                }
            })
            ->distinct()
            ->orderBy('permissions.code')
            ->pluck('permissions.code')
            ->map(fn (mixed $code): string => (string) $code)
            ->all();
    }

    public function lockGlobalPermission(Organization $organization, Membership $actor, string $permissionCode): Membership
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
            ->where('ra.organization_id', $organization->id)->where('ra.member_id', $member->id)->whereNull('ra.unit_id')
            ->where('ra.starts', '<=', $time)
            // Exclusive end protects a transaction at the instant of revocation.
            ->where(fn ($query) => $query->whereNull('ra.ends')->orWhere('ra.ends', '>', $time))
            ->whereIn('p.code', $this->permissionCandidates($permissionCode))
            ->orderBy('ra.id')->orderBy('rp.id')
            ->lock(DB::getDriverName() === 'pgsql' ? 'for share of ra, rp, p' : true)
            ->first(['ra.id as assignment_id', 'rp.id as grant_id', 'p.id as permission_id']);
        if ($grant === null) {
            throw new AuthorizationException;
        }

        return $member;
    }

    public function hasPermission(User $user, Organization $organization, string $permissionCode, ?int $unitId = null): bool
    {
        $membership = $this->activeMembership($user, $organization);
        if (! $membership) {
            return false;
        }

        $codes = $this->effectivePermissionCodes($membership, $unitId);

        return array_intersect($this->permissionCandidates($permissionCode), $codes) !== [];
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
