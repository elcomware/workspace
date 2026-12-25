<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullGenerationDispatch::class)]
interface GenerationDispatch
{
    public function available(): bool;

    /** Current verified buyer and exact reservation queued after commit; true is not completed output. */
    public function request(Organization $organization, User $buyer, int $reservationId): bool;
}
