<?php

namespace Modules\Payroll\Http\Controllers;

use App\Contracts\People\EmploymentTerms;
use App\Http\Controllers\FinancialConfigurationReviewController;
use App\Support\FinancialConfigurationKind;
use App\Support\FinancialConfigurationVersion;
use Modules\Payroll\Models\PayrollEstimateEmployer;
use Modules\Payroll\Services\PayrollReviewedVersions;

final class PayrollEmployerConfigurationReviewController extends FinancialConfigurationReviewController
{
    protected function kind(): FinancialConfigurationKind
    {
        return FinancialConfigurationKind::PayrollEmployer;
    }

    protected function version(int $organizationId, int $entityId, int $versionId): ?FinancialConfigurationVersion
    {
        $assertion = PayrollEstimateEmployer::query()->where('organization_id', $organizationId)->where('legal_entity_id', $entityId)->whereKey($versionId)->first();
        if ($assertion === null) {
            return null;
        }
        $term = app(EmploymentTerms::class)->find($organizationId, $assertion->employment_contract_id);

        return $term === null ? null : PayrollReviewedVersions::employer($assertion, $term);
    }
}
