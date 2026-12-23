<?php

namespace App\Contracts\People;

final class NullReviewStaffDirectory implements ReviewStaffDirectory
{
    public function onDate(int $organizationId, string $date): array
    {
        return [];
    }

    public function membershipIdForEmployee(int $organizationId, int $employeeId, string $date): ?int
    {
        return null;
    }

    public function managerMembershipId(int $organizationId, int $employeeId, string $date): ?int
    {
        return null;
    }

    public function employeeIdsForMember(int $organizationId, int $membershipId, string $date, ?array $candidates = null): array
    {
        return [];
    }

    public function managedEmployeeIds(int $organizationId, int $membershipId, string $date): array
    {
        return [];
    }

    public function lockSubjectEmployee(int $organizationId, int $membershipId, int $employeeId, string $date): bool
    {
        return false;
    }
}
