<?php

namespace App\Contracts\Commerce;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullGenerationOutputRenderer::class)]
interface GenerationOutputRenderer
{
    /** Resolve the exact actual execution pin and render outside the authority transaction. */
    public function render(int $organizationId, int $reservationId, string $executionId): ?GeneratedOutputBytes;

    /** Caller final commit transaction: fresh actual execution and exact current payload digest, no bytes. */
    public function stillValid(int $organizationId, int $reservationId, string $executionId, string $payloadDigest): bool;
}
