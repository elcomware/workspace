<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullGeneratedOutputAccess::class)]
interface GeneratedOutputAccess
{
    /** Fresh current authenticated buyer, exact completed output and grant; never inferred from payment status. */
    public function current(Organization $organization, User $buyer, int $outputId): ?PrivateGeneratedOutput;
}
