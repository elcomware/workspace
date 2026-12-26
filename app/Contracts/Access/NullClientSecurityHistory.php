<?php

namespace App\Contracts\Access;

use App\Models\Organization;

final class NullClientSecurityHistory implements ClientSecurityHistory
{
    public function clientSecurity(Organization $organization, int $userId, int $page): array
    {
        return ['events' => [], 'page' => $page, 'hasMore' => false];
    }
}
