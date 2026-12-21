<?php

namespace App\Contracts\Finance;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullClientInvoices::class)]
interface ClientInvoices
{
    /** @return list<ClientInvoice> */
    public function issued(int $organizationId, int $accountId, int $projectId): array;
}
