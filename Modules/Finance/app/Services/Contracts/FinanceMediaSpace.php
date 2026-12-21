<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Media\MediaSpaceDefinition;
use App\Contracts\Media\MediaSpaceProvider;

final class FinanceMediaSpace implements MediaSpaceProvider
{
    public function spacesFor(int $organizationId): array
    {
        return [
            new MediaSpaceDefinition(
                key: 'finance',
                title: 'Finance & Accounting',
                module: 'finance',
                classification: 'restricted',
                publicCapable: false,
                restrictedRoot: true,
                retentionDays: 2555,
                quotaBytes: 5_368_709_120,
                defaultFolders: ['Invoices', 'Receipts', 'Statements'],
            ),
        ];
    }
}
