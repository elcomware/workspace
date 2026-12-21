<?php

namespace App\Contracts\Finance;

final class NullClientInvoices implements ClientInvoices
{
    /** @return list<ClientInvoice> */
    public function issued(int $organizationId, int $accountId, int $projectId): array
    {
        return [];
    }
}
