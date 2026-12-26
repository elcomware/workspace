<?php

namespace App\Contracts\Sales;

use Illuminate\Container\Attributes\Bind;
use Illuminate\Database\Query\Builder;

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

    /** @return list<ClientContact> At most 25 scoped invitation choices. */
    public function invitationChoices(int $organizationId, int $accountId, string $search): array;

    public function find(int $organizationId, int $contactId): ?ClientContact;

    /** Transactional current contact witness for order-specific identity proof. */
    public function lock(int $organizationId, int $contactId): ?ClientContact;

    /** @param list<int> $contactIds
     * @return array<int,int> Current scoped account ids keyed by requested contact id.
     */
    public function accountIdsForContacts(int $organizationId, array $contactIds): array;

    /**
     * Composable, tenant/account-scoped SELECT exposing only contact_id.
     * Null means the source is unavailable, not a confirmed empty account.
     */
    public function accountContactIdQuery(int $organizationId, int $accountId): ?Builder;

    /** @return array<int, string> Contract reference keyed by id, sorted by reference. */
    public function contractReferences(int $organizationId): array;

    /** True when the contract exists in the organisation and was signed with the account. */
    public function contractBelongsToAccount(int $organizationId, int $contractId, int $accountId): bool;
}
