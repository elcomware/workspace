<?php

namespace App\Contracts\People;

final class NullEmploymentTerms implements EmploymentTerms
{
    public function forOrganization(int $organizationId): array
    {
        return [];
    }

    public function find(int $organizationId, int $contractId): ?EmploymentTerm
    {
        return null;
    }

    public function lock(int $organizationId, int $contractId): ?EmploymentTerm
    {
        return null;
    }

    public function estimateChoices(int $organizationId, ?array $contractIds = null): array
    {
        return [];
    }
}
