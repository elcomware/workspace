<?php

namespace App\Contracts\Sales;

use Illuminate\Container\Attributes\Bind;

/**
 * People at client accounts and the contracts signed with those accounts, for
 * portal invitations and project set-up.
 * Implemented by the Sales module.
 */
#[Bind(NullClientContacts::class)]
interface ClientContacts
{
    /** @return list<ClientContact> Contacts sorted by name. */
    public function contacts(int $organizationId): array;

    public function find(int $organizationId, int $contactId): ?ClientContact;

    /** @param list<int> $contactIds
     * @return array<int,int> Current scoped account ids keyed by requested contact id.
     */
    public function accountIdsForContacts(int $organizationId, array $contactIds): array;

    /** @return array<int, string> Contract reference keyed by id, sorted by reference. */
    public function contractReferences(int $organizationId): array;

    /** True when the contract exists in the organisation and was signed with the account. */
    public function contractBelongsToAccount(int $organizationId, int $contractId, int $accountId): bool;
}
