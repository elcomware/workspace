<?php

namespace App\Contracts\Commerce;

use JsonSerializable;
use LogicException;

/** Internal deterministic renderer result, never directly serialized to a request or log. */
final readonly class GeneratedOutputBytes implements JsonSerializable
{
    public function __construct(public string $format, public string $payloadDigest, #[\SensitiveParameter] public string $bytes) {}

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
