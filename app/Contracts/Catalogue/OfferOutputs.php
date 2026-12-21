<?php

namespace App\Contracts\Catalogue;

use Illuminate\Container\Attributes\Bind;

/**
 * The outputs (deliverable types) catalogue offers promise, so delivery can
 * link a deliverable to what was sold.
 * Implemented by the Catalogue module.
 */
#[Bind(NullOfferOutputs::class)]
interface OfferOutputs
{
    /** @return array<int, string> Output title keyed by id, sorted by title. */
    public function titles(int $organizationId): array;

    public function exists(int $organizationId, int $outputId): bool;
}
