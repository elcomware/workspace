<?php

namespace App\Contracts\Commerce;

final class NullGenerationOutputRenderer implements GenerationOutputRenderer
{
    public function render(int $organizationId, int $reservationId, string $executionId): ?GeneratedOutputBytes
    {
        return null;
    }

    public function stillValid(int $organizationId, int $reservationId, string $executionId, string $payloadDigest): bool
    {
        return false;
    }
}
