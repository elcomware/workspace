<?php

namespace App\Contracts\Commerce;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullGenerationExecutionAuthority::class)]
interface GenerationExecutionAuthority
{
    /** Caller transaction. Exact actual running attempt, current canonical grant and durable full evidence only. */
    public function lock(int $organizationId, int $reservationId, string $executionId): ?GenerationExecutionWitness;
}
