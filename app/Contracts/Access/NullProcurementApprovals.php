<?php

namespace App\Contracts\Access;

use App\Models\Membership;
use App\Models\Organization;
use RuntimeException;

final class NullProcurementApprovals implements ProcurementApprovals
{
    public function reviewerChoices(Organization $org, Membership $actor): array
    {
        return [];
    }

    public function statuses(Organization $org, Membership $actor, array $approvalIds): array
    {
        return [];
    }

    public function open(Organization $org, Membership $actor, int $reviewerId, string $binding): int
    {
        throw new RuntimeException('Procurement review is unavailable.');
    }

    public function assignedState(Organization $org, Membership $actor, int $approvalId, string $binding): ?array
    {
        return null;
    }

    public function decide(Organization $org, Membership $actor, int $approvalId, string $binding, string $decision, ?string $reason): string
    {
        throw new RuntimeException('Procurement review is unavailable.');
    }
}
