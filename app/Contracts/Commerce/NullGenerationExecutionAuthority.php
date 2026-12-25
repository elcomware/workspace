<?php

namespace App\Contracts\Commerce;

final class NullGenerationExecutionAuthority implements GenerationExecutionAuthority
{
    public function lock(int $organizationId, int $reservationId, string $executionId): ?GenerationExecutionWitness
    {
        return null;
    }
}
