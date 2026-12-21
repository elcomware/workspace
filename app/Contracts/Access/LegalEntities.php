<?php

namespace App\Contracts\Access;

use Illuminate\Container\Attributes\Bind;

/**
 * The legal entities of an organisation and which one is primary.
 * Implemented by the Access module.
 */
#[Bind(NullLegalEntities::class)]
interface LegalEntities
{
    /** @return list<LegalEntitySummary> */
    public function forOrganization(int $organizationId): array;

    public function primary(int $organizationId): ?LegalEntitySummary;

    public function find(int $organizationId, int $id): ?LegalEntitySummary;
}
