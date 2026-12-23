<?php

namespace App\Contracts\People;

final class NullReviewStaffDirectory implements ReviewStaffDirectory
{
    public function onDate(int $organizationId, string $date): array
    {
        return [];
    }

    public function employeeIdsForMember(int $organizationId, int $membershipId, string $date, ?array $candidates = null): array
    {
        return [];
    }
}
