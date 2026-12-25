<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullGenerationGrantAccess::class)]
interface GenerationGrantAccess
{
    /** Current exact verified buyer and existing generation grant. Never authorizes another request by itself. */
    public function current(Organization $organization, User $buyer, int $grantId): ?GenerationGrantWitness;
}
