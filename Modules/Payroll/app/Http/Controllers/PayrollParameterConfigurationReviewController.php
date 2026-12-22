<?php

namespace Modules\Payroll\Http\Controllers;

use App\Http\Controllers\FinancialConfigurationReviewController;
use App\Support\FinancialConfigurationKind;
use App\Support\FinancialConfigurationVersion;
use Modules\Payroll\Models\PayrollEstimateParameterVersion;

final class PayrollParameterConfigurationReviewController extends FinancialConfigurationReviewController
{
    protected function kind(): FinancialConfigurationKind
    {
        return FinancialConfigurationKind::Payroll;
    }

    protected function version(int $organizationId, int $entityId, int $versionId): ?FinancialConfigurationVersion
    {
        $source = PayrollEstimateParameterVersion::query()->where('organization_id', $organizationId)->where('legal_entity_id', $entityId)->whereKey($versionId)->first();

        return $source === null ? null : new FinancialConfigurationVersion(
            $source->recorded_by, $source->provenance, $source->source_reference, $source->effective_from->toDateString(),
            $source->effective_to?->toDateString(), ['code' => $source->code, 'label' => $source->label, 'method' => $source->method, 'value' => $source->value, 'currency' => $source->currency],
        );
    }
}
