<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use App\Models\User;

final class NullGenerationGrantAccess implements GenerationGrantAccess
{
    public function current(Organization $organization, User $buyer, int $grantId): ?GenerationGrantWitness
    {
        return null;
    }
}
