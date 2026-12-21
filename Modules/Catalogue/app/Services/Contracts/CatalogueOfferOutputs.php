<?php

namespace Modules\Catalogue\Services\Contracts;

use App\Contracts\Catalogue\OfferOutputs;
use Modules\Catalogue\Models\OfferOutput;

/** Catalogue's implementation of the core offer outputs directory. */
final class CatalogueOfferOutputs implements OfferOutputs
{
    public function titles(int $organizationId): array
    {
        $titles = [];
        foreach (OfferOutput::query()->where('organization_id', $organizationId)->orderBy('title')->get(['id', 'title']) as $output) {
            $titles[$output->id] = $output->title;
        }

        return $titles;
    }

    public function exists(int $organizationId, int $outputId): bool
    {
        return OfferOutput::query()->where('organization_id', $organizationId)->whereKey($outputId)->exists();
    }
}
