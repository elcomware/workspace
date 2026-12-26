<?php

namespace App\Contracts\Learning;

use App\Models\User;

final class NullClientLearningResults implements ClientLearningResults
{
    public function read(User $viewer, ?int $grantId, string $search, int $coursePage, int $page, string $tab): ?array
    {
        return null;
    }
}
