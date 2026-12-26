<?php

namespace App\Contracts\Sales;

use Illuminate\Database\Query\Builder;

final class NullClientContacts implements ClientContacts
{
    public function contacts(int $organizationId): array
    {
        return [];
    }

    public function invitationChoices(int $organizationId, int $accountId, string $search): array
    {
        return [];
    }

    public function find(int $organizationId, int $contactId): ?ClientContact
    {
        return null;
    }

    public function lock(int $organizationId, int $contactId): ?ClientContact
    {
        return null;
    }

    public function accountIdsForContacts(int $organizationId, array $contactIds): array
    {
        return [];
    }

    public function accountContactIdQuery(int $organizationId, int $accountId): ?Builder
    {
        return null;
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
