<?php

namespace App\Contracts\Delivery;

final class NullClientContextLock implements ClientContextLock
{
    public function lockClientContext(int $organizationId, int $projectId, int $expectedAccountId): bool
    {
        return false;
    }
}
