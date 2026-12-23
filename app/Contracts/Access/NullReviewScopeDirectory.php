<?php

namespace App\Contracts\Access;

final class NullReviewScopeDirectory implements ReviewScopeDirectory
{
    public function onDate(int $organizationId, string $date): ReviewScopeSnapshot
    {
        return new ReviewScopeSnapshot([], [], []);
    }

    public function leadMembershipId(int $organizationId, string $scope, int $scopeId, string $date): ?int
    {
        return null;
    }

    public function ledIds(int $organizationId, int $membershipId, string $scope, ?array $candidates = null): array
    {
        return [];
    }
}
