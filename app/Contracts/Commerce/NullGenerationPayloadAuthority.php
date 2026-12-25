<?php

namespace App\Contracts\Commerce;

final class NullGenerationPayloadAuthority implements GenerationPayloadAuthority
{
    public function lock(int $organizationId, int $buyerUserId, int $orderId, int $lineId, string $payloadId): ?ValidatedGenerationPayload
    {
        return null;
    }
}
