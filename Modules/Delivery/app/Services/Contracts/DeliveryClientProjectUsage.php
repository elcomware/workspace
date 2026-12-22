<?php

namespace Modules\Delivery\Services\Contracts;

use App\Contracts\Delivery\ClientProjectUsage;
use Modules\Delivery\Models\Project;

final class DeliveryClientProjectUsage implements ClientProjectUsage
{
    /**
     * @param  list<int>  $accountIds
     * @return list<int>
     */
    public function accountsWithProjects(int $organizationId, array $accountIds): array
    {
        return array_values(Project::query()->where('organization_id', $organizationId)->whereIn('account_id', $accountIds)->distinct()->pluck('account_id')->map(static fn ($id): int => (int) $id)->all());
    }
}
