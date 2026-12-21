<?php

namespace App\Contracts\Support;

use Illuminate\Container\Attributes\Bind;

/**
 * Unresolved support tickets per project, for project reports.
 * Implemented by the Support module.
 */
#[Bind(NullProjectTickets::class)]
interface ProjectTickets
{
    /**
     * @param  list<int>|null  $grantIds
     * @return array<int, int> project id => open ticket count
     */
    public function openByProject(int $organizationId, ?array $grantIds = null): array;
}
