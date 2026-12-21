<?php

namespace App\Contracts\Access;

use App\Models\Membership;
use App\Models\Organization;
use RuntimeException;

/** Without the Access module nothing can be approved: opening a request fails loudly. */
final class NullApprovals implements Approvals
{
    public function open(Organization $organization, Membership $requester, string $subject): int
    {
        throw new RuntimeException('Approvals are unavailable: the Access module is not enabled.');
    }

    public function statuses(int $organizationId, array $approvalIds): array
    {
        return [];
    }

    public function exists(int $organizationId, int $approvalId): bool
    {
        return false;
    }
}
