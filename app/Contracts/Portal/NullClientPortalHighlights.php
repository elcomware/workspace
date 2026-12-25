<?php

namespace App\Contracts\Portal;

use App\Models\User;

final class NullClientPortalHighlights implements ClientPortalHighlights
{
    public function forUser(User $user, array $projects, array $learning, ?string $ordersUrl): array
    {
        return ['project' => null, 'learning' => null, 'nextSession' => null, 'latestOrder' => null, 'support' => null];
    }
}
