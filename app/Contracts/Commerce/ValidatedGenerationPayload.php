<?php

namespace App\Contracts\Commerce;

/** Server-prepared exact input witness. Never a browser digest, path, executable or raw personal content. */
final readonly class ValidatedGenerationPayload
{
    public function __construct(
        public int $organizationId,
        public int $buyerUserId,
        public int $orderId,
        public int $lineId,
        public string $payloadId,
        public string $capabilityKey,
        public string $capabilityVersion,
        public string $format,
        public string $digest,
    ) {}
}
