<?php

namespace App\Contracts\Catalogue;

final class NullOfferOutputs implements OfferOutputs
{
    public function titles(int $organizationId): array
    {
        return [];
    }

    public function exists(int $organizationId, int $outputId): bool
    {
        return false;
    }
}
