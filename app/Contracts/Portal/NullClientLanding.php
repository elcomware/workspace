<?php

namespace App\Contracts\Portal;

final class NullClientLanding implements ClientLanding
{
    /** @return list<SharedProject> */
    public function projects(int $userId): array
    {
        return [];
    }

    public function destination(int $userId): ?string
    {
        return null;
    }
}
