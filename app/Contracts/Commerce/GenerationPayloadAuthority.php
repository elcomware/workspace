<?php

namespace App\Contracts\Commerce;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullGenerationPayloadAuthority::class)]
interface GenerationPayloadAuthority
{
    /** Caller transaction. Resolve current validated server-owned payload and exact buyer/line; no raw content or side effect. */
    public function lock(int $organizationId, int $buyerUserId, int $orderId, int $lineId, string $payloadId): ?ValidatedGenerationPayload;
}
