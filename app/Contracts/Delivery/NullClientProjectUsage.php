<?php

namespace App\Contracts\Delivery;

final class NullClientProjectUsage implements ClientProjectUsage
{
    /**
     * @param  list<int>  $accountIds
     * @return list<int>
     */
    public function accountsWithProjects(int $organizationId, array $accountIds): array
    {
        // Without the authoritative project provider, refuse to change codes.
        return $accountIds;
    }
}
