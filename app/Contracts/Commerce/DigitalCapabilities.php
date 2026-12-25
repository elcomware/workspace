<?php

namespace App\Contracts\Commerce;

use App\Contracts\Catalogue\FulfilmentKind;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullDigitalCapabilities::class)]
interface DigitalCapabilities
{
    /** A real registered implementation must support the exact version. */
    public function find(int $organizationId, FulfilmentKind $kind, string $key, string $version): ?DigitalCapability;

    /** @return list<DigitalCapability> Known, supported options only. */
    public function options(int $organizationId, FulfilmentKind $kind): array;
}
