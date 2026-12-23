<?php

namespace App\Contracts\Access;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullReviewScopeDirectory::class)]
interface ReviewScopeDirectory
{
    /**
     * Current unit and team structure, dated assignments, and current account status.
     * Historical lead assignments are not available in Access and must be confirmed.
     *
     * @param  string  $date  ISO local calendar date (YYYY-MM-DD)
     */
    public function onDate(int $organizationId, string $date): ReviewScopeSnapshot;

    /** Current active lead of one exact unit or team. */
    public function leadMembershipId(int $organizationId, string $scope, int $scopeId, string $date): ?int;

    /**
     * Current units or teams led by one active member; no roster or names.
     *
     * @param  list<int>|null  $candidates
     * @return list<int>
     */
    public function ledIds(int $organizationId, int $membershipId, string $scope, ?array $candidates = null): array;
}
