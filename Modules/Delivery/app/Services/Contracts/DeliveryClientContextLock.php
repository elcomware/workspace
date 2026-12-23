<?php

namespace Modules\Delivery\Services\Contracts;

use App\Contracts\Delivery\ClientContextLock;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Models\Project;

final class DeliveryClientContextLock implements ClientContextLock
{
    public static function supportsCurrentTransaction(): bool
    {
        if (DB::transactionLevel() === 0) {
            return false;
        }

        return DB::getDriverName() === 'sqlite'
            || (DB::getDriverName() === 'pgsql' && DB::selectOne('SHOW transaction_isolation')?->transaction_isolation === 'read committed');
    }

    public function lockClientContext(int $organizationId, int $projectId, int $expectedAccountId): bool
    {
        if ($expectedAccountId < 1 || ! self::supportsCurrentTransaction()) {
            return false;
        }

        $project = Project::query()->where('organization_id', $organizationId)->whereKey($projectId)->lockForUpdate()->first(['account_id']);

        return $project instanceof Project && $project->account_id === $expectedAccountId;
    }
}
