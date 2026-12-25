<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use App\Models\User;

final class NullGenerationDispatch implements GenerationDispatch
{
    public function available(): bool
    {
        return false;
    }

    public function request(Organization $organization, User $buyer, int $reservationId): bool
    {
        return false;
    }
}
