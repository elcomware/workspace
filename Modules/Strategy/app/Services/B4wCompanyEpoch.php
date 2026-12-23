<?php

namespace Modules\Strategy\Services;

use Illuminate\Support\Facades\DB;
use LogicException;

/** A real row update makes competing rules/publication transactions conflict under MVCC. */
final class B4wCompanyEpoch
{
    public function bump(int $organizationId, int $planId, int $year): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('The company rule generation requires a transaction.');
        }
        $scope = ['organization_id' => $organizationId, 'plan_id' => $planId, 'year' => $year];
        DB::table('b4w_company_epochs')->insertOrIgnore($scope + ['generation' => 0]);
        $updated = DB::table('b4w_company_epochs')->where($scope)->increment('generation');
        if ($updated !== 1) {
            throw new LogicException('Unable to advance the company rule generation.');
        }
    }
}
