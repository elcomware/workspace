<?php

namespace App\Contracts\Commerce;

use App\Contracts\Catalogue\FulfilmentKind;

final class NullDigitalCapabilities implements DigitalCapabilities
{
    public function find(int $organizationId, FulfilmentKind $kind, string $key, string $version): ?DigitalCapability
    {
        return null;
    }

    public function options(int $organizationId, FulfilmentKind $kind): array
    {
        return [];
    }
}
