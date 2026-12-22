<?php

namespace App\Contracts\Delivery;

use Illuminate\Container\Attributes\Bind;

/** Existing projects lock their client's short code irrespective of project status. */
#[Bind(NullClientProjectUsage::class)]
interface ClientProjectUsage
{
    /**
     * @param  list<int>  $accountIds
     * @return list<int>
     */
    public function accountsWithProjects(int $organizationId, array $accountIds): array;
}
