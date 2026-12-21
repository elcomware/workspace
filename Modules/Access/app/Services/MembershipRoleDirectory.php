<?php

namespace Modules\Access\Services;

use App\Contracts\Access\MembershipRoles;
use Modules\Access\Models\RoleAssignment;

final class MembershipRoleDirectory implements MembershipRoles
{
    public function primaryRoleTitle(int $userId, int $organizationId): ?string
    {
        $title = RoleAssignment::query()
            ->join('memberships', 'memberships.id', '=', 'role_assignments.member_id')
            ->join('roles', 'roles.id', '=', 'role_assignments.role_id')
            ->where('memberships.organization_id', $organizationId)
            ->where('memberships.user_id', $userId)
            ->where('memberships.status', 'active')
            ->where('role_assignments.starts', '<=', now())
            ->where(fn ($q) => $q->whereNull('role_assignments.ends')->orWhere('role_assignments.ends', '>', now()))
            ->orderBy('role_assignments.id')
            ->value('roles.title');

        return is_string($title) ? $title : null;
    }

    /** @param list<int> $memberIds
     * @return array<int,int> Current primary role ids keyed by active membership.
     */
    public function primaryRoleIds(int $organizationId, array $memberIds): array
    {
        $roles = [];
        $assignments = RoleAssignment::query()->where('organization_id', $organizationId)->whereIn('member_id', $memberIds)->whereHas('membership', fn ($query) => $query->where('status', 'active'))->where('starts', '<=', now())->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>', now()))->orderBy('id')->get();
        foreach ($assignments as $assignment) {
            $roles[$assignment->member_id] ??= $assignment->role_id;
        }

        return $roles;
    }
}
