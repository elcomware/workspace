<?php

namespace App\Contracts\People;

use Illuminate\Container\Attributes\Bind;

/**
 * Current colleagues of an organisation: names, units and reporting lines.
 * Implemented by the People module.
 */
#[Bind(NullStaffDirectory::class)]
interface StaffDirectory
{
    /** @return list<StaffMember> Current colleagues, sorted by name. */
    public function forOrganization(int $organizationId): array;

    public function find(int $organizationId, int $employeeId): ?StaffMember;

    public function forMembership(int $organizationId, int $membershipId): ?StaffMember;
}
