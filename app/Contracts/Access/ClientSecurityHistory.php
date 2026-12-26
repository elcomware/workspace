<?php

namespace App\Contracts\Access;

use App\Models\Organization;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullClientSecurityHistory::class)]
interface ClientSecurityHistory
{
    /** @return array<string,mixed> Narrow client security event projection. Caller authorizes tenant, account and audit access. */
    public function clientSecurity(Organization $organization, int $userId, int $page): array;
}
