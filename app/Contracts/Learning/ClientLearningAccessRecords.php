<?php

namespace App\Contracts\Learning;

use App\Models\Organization;

/** Staff account access register; no grades, learning content, or private document URLs. */
interface ClientLearningAccessRecords
{
    /** @return array<string,mixed> */
    public function read(Organization $organization, int $clientId, bool $emailVerified, int $page): array;
}
