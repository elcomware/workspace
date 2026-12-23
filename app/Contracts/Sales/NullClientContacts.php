<?php

namespace App\Contracts\Sales;

final class NullClientContacts implements ClientContacts
{
    public function contacts(int $organizationId): array
    {
        return [];
    }

    public function find(int $organizationId, int $contactId): ?ClientContact
    {
        return null;
    }

    public function accountIdsForContacts(int $organizationId, array $contactIds): array
    {
        return [];
    }

    public function contractReferences(int $organizationId): array
    {
        return [];
    }

    public function contractBelongsToAccount(int $organizationId, int $contractId, int $accountId): bool
    {
        return false;
    }
}
