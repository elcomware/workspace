<?php

namespace Modules\Portal\Services;

use App\Contracts\Delivery\ClientProject;
use App\Contracts\Sales\ClientContacts;
use Modules\Portal\Models\PortalAccess;

final class PortalGrantEligibility
{
    public function __construct(private readonly ClientContacts $contacts) {}

    /** @param list<int> $contactIds
     * @return array<int,int>
     */
    public function contactAccounts(int $organizationId, array $contactIds): array
    {
        return $this->contacts->accountIdsForContacts($organizationId, $contactIds);
    }

    /** @param array<int,int>|null $contactAccounts Current org-scoped map when resolving multiple grants. */
    public function allows(PortalAccess $grant, ClientProject $project, ?array $contactAccounts = null): bool
    {
        if (! $grant->isActive() || ! $project->clientAccess || $grant->project_id !== $project->id) {
            return false;
        }

        $accountId = $contactAccounts === null
            ? $this->contacts->find($grant->organization_id, $grant->contact_id)?->accountId
            : ($contactAccounts[$grant->contact_id] ?? null);

        return $accountId === $project->accountId;
    }
}
