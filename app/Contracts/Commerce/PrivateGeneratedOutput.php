<?php

namespace App\Contracts\Commerce;

use JsonSerializable;
use LogicException;

/** Fresh authenticated completed-output bytes. Private in-process value, not a reusable token or serializable DTO. */
final readonly class PrivateGeneratedOutput implements JsonSerializable
{
    public function __construct(
        public int $outputId,
        public int $orderId,
        public int $grantId,
        public string $format,
        public string $sha256,
        public int $byteCount,
        #[\SensitiveParameter] public string $bytes,
    ) {}

    /** @return array{} */
    public function jsonSerialize(): array
    {
        return [];
    }

    /** @return array{} */
    public function __debugInfo(): array
    {
        return [];
    }

    /** @return never */
    public function __serialize(): array
    {
        throw new LogicException('Private generated output cannot be serialized.');
    }
}
