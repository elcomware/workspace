<?php

namespace App\Contracts\Access;

final class NullMembershipRoles implements MembershipRoles
{
    public function primaryRoleTitle(int $userId, int $organizationId): ?string
    {
        return null;
    }

    public function primaryRoleTitles(int $organizationId, array $memberIds): array
    {
        return [];
    }

    /** @param list<int> $memberIds
     * @return array<int,int> Current primary role ids keyed by active membership.
     */
    public function primaryRoleIds(int $organizationId, array $memberIds): array
    {
        return [];
    }
}
