<?php

namespace Modules\Access\Services\Contracts;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Access\Models\LegalEntity;

final class LegalEntityDirectory implements LegalEntities
{
    public function forOrganization(int $organizationId): array
    {
        $summaries = LegalEntity::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->orderByDesc('is_primary')
            ->orderBy('name')
            ->get()
            ->map(fn (LegalEntity $entity): LegalEntitySummary => $this->summary($entity))
            ->all();

        return array_values($summaries);
    }

    public function primary(int $organizationId): ?LegalEntitySummary
    {
        $entity = LegalEntity::query()
            ->where('organization_id', $organizationId)
            ->where('is_primary', true)
            ->first();

        return $entity instanceof LegalEntity ? $this->summary($entity) : null;
    }

    public function find(int $organizationId, int $id): ?LegalEntitySummary
    {
        $entity = LegalEntity::query()
            ->where('organization_id', $organizationId)
            ->whereKey($id)
            ->first();

        return $entity instanceof LegalEntity ? $this->summary($entity) : null;
    }

    public function lock(int $organizationId, ?int $id): ?LegalEntitySummary
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('A legal entity lock requires an active transaction.');
        }

        $query = LegalEntity::query()->where('organization_id', $organizationId);
        $entity = ($id === null ? $query->where('is_primary', true) : $query->whereKey($id))
            ->lockForUpdate()->first();

        return $entity instanceof LegalEntity ? $this->summary($entity) : null;
    }

    private function summary(LegalEntity $entity): LegalEntitySummary
    {
        return new LegalEntitySummary(
            id: $entity->id,
            name: $entity->name,
            legalForm: $entity->legal_form,
            country: $entity->country,
            currency: $entity->currency,
            packCode: $entity->pack_code,
            fiscalYearStartMonth: $entity->fiscal_year_start_month,
            taxId: $entity->tax_id,
            registrationNumber: $entity->registration_number,
            isPrimary: $entity->is_primary,
            status: $entity->status,
            address: $entity->address,
            code: $entity->code,
        );
    }
}
