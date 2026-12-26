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
            ->whereNull('role_assignments.team_id')->where('role_assignments.starts', '<=', now())
            ->where(fn ($q) => $q->whereNull('role_assignments.ends')->orWhere('role_assignments.ends', '>', now()))
            ->orderBy('role_assignments.id')
            ->value('roles.title');

        return is_string($title) ? $title : null;
    }

    public function primaryRoleTitles(int $organizationId, array $memberIds): array
    {
        if ($memberIds === []) {
            return [];
        }
        $now = now();
        $assignments = RoleAssignment::query()
            ->join('memberships', function ($join): void {
                $join->on('memberships.id', '=', 'role_assignments.member_id')
                    ->on('memberships.organization_id', '=', 'role_assignments.organization_id');
            })
            ->join('roles', function ($join): void {
                $join->on('roles.id', '=', 'role_assignments.role_id')
                    ->on('roles.organization_id', '=', 'role_assignments.organization_id');
            })
            ->where('role_assignments.organization_id', $organizationId)
            ->where('memberships.status', 'active')
            ->whereIn('role_assignments.member_id', $memberIds)
            ->whereNull('role_assignments.team_id')->where('role_assignments.starts', '<=', $now)
            ->where(fn ($q) => $q->whereNull('role_assignments.ends')->orWhere('role_assignments.ends', '>', $now))
            ->orderBy('role_assignments.id')
            ->get(['role_assignments.member_id', 'roles.title']);

        $titles = [];
        foreach ($assignments as $assignment) {
            $titles[$assignment->member_id] ??= (string) $assignment->getAttribute('title');
        }

        return $titles;
    }

    /** @param list<int> $memberIds
     * @return array<int,int> Current primary role ids keyed by active membership.
     */
    public function primaryRoleIds(int $organizationId, array $memberIds): array
    {
        $roles = [];
        $assignments = RoleAssignment::query()->where('organization_id', $organizationId)->whereIn('member_id', $memberIds)->whereHas('membership', fn ($query) => $query->where('status', 'active'))->whereNull('team_id')->where('starts', '<=', now())->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>', now()))->orderBy('id')->get();
        foreach ($assignments as $assignment) {
            $roles[$assignment->member_id] ??= $assignment->role_id;
        }

        return $roles;
    }
}
