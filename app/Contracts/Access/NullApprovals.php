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

    public function openConfiguration(Organization $organization, Membership $requester, int $reviewerId, ConfigurationApproval $context): int
    {
        throw new RuntimeException('Approvals are unavailable: the Access module is not enabled.');
    }

    public function decideConfiguration(Organization $organization, Membership $actor, int $approvalId, string $binding, string $decision): string
    {
        throw new RuntimeException('Approvals are unavailable: the Access module is not enabled.');
    }

    public function configurationReviewers(int $organizationId, int $requesterUserId, int $authorUserId, ?string $search = null, ?int $limit = null, ?int $onlyId = null): array
    {
        return [];
    }

    public function configurationState(int $organizationId, int $approvalId, string $binding): ?array
    {
        return null;
    }

    public function statuses(int $organizationId, array $approvalIds): array
    {
        return [];
    }

    public function timings(int $organizationId, array $approvalIds): array
    {
        return [];
    }

    public function exists(int $organizationId, int $approvalId): bool
    {
        return false;
    }
}
