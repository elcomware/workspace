<?php

namespace App\Contracts\People;

final class NullStaffDirectory implements StaffDirectory
{
    public function forOrganization(int $organizationId): array
    {
        return [];
    }

    public function find(int $organizationId, int $employeeId): ?StaffMember
    {
        return null;
    }

    public function forMembership(int $organizationId, int $membershipId): ?StaffMember
    {
        return null;
    }
}
