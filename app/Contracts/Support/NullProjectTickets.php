<?php

namespace App\Contracts\Support;

final class NullProjectTickets implements ProjectTickets
{
    /** @param list<int>|null $grantIds */
    public function openByProject(int $organizationId, ?array $grantIds = null): array
    {
        return [];
    }
}
