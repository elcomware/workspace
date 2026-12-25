<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use App\Models\User;

final class NullGeneratedOutputAccess implements GeneratedOutputAccess
{
    public function current(Organization $organization, User $buyer, int $outputId): ?PrivateGeneratedOutput
    {
        return null;
    }
}
