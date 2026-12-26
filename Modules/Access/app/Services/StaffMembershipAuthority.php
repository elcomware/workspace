<?php

namespace Modules\Access\Services;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

final class StaffMembershipAuthority
{
    /** Protected organisation administrators must use the separate ownership-recovery process. */
    public function canChange(Organization $organization, Membership $actor, int $targetId): bool
    {
        if ($targetId === $actor->id) {
            return false;
        }

        return ! DB::table('role_assignments as a')->where('a.organization_id', $organization->id)->where('a.member_id', $targetId)
            ->where(fn ($window) => $window->whereNull('a.ends')->orWhere('a.ends', '>', now()))
            ->join('roles as r', fn ($join) => $join->on('r.organization_id', 'a.organization_id')->on('r.id', 'a.role_id'))
            ->where(fn ($q) => $q->where('r.code', 'executive_director')->orWhereExists(fn ($p) => $p->selectRaw('1')->from('role_permissions as rp')
                ->join('permissions as permission', fn ($j) => $j->on('permission.organization_id', 'rp.organization_id')->on('permission.id', 'rp.permission_id'))
                ->whereColumn('rp.organization_id', 'a.organization_id')->whereColumn('rp.role_id', 'a.role_id')->where('permission.code', 'access.manage')))->exists();
    }
}
