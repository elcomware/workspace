<?php

namespace App\Contracts\Access;

use Illuminate\Container\Attributes\Bind;

/**
 * The roles a workspace member holds in an organisation.
 * Implemented by the Access module.
 */
#[Bind(NullMembershipRoles::class)]
interface MembershipRoles
{
    /** Title of the member's earliest current role, e.g. "Executive Director". */
    public function primaryRoleTitle(int $userId, int $organizationId): ?string;

    /**
     * @param  list<int>  $memberIds
     * @return array<int, string> Earliest current role titles keyed by active membership.
     */
    public function primaryRoleTitles(int $organizationId, array $memberIds): array;

    /** @param list<int> $memberIds
     * @return array<int,int> Current primary role ids keyed by active membership.
     */
    public function primaryRoleIds(int $organizationId, array $memberIds): array;
}
