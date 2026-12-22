<?php

namespace Modules\Payroll\Http\Controllers;

use App\Http\Controllers\FinancialConfigurationReviewController;
use App\Support\FinancialConfigurationKind;
use App\Support\FinancialConfigurationVersion;
use Modules\Payroll\Models\PayrollEstimateParameterVersion;
use Modules\Payroll\Services\PayrollReviewedVersions;

final class PayrollParameterConfigurationReviewController extends FinancialConfigurationReviewController
{
    protected function kind(): FinancialConfigurationKind
    {
        return FinancialConfigurationKind::Payroll;
    }

    protected function version(int $organizationId, int $entityId, int $versionId): ?FinancialConfigurationVersion
    {
        $source = PayrollEstimateParameterVersion::query()->where('organization_id', $organizationId)->where('legal_entity_id', $entityId)->whereKey($versionId)->first();

        return $source === null ? null : PayrollReviewedVersions::parameter($source);
    }
}
