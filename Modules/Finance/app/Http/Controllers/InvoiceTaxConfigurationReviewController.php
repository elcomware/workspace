<?php

namespace Modules\Finance\Http\Controllers;

use App\Http\Controllers\FinancialConfigurationReviewController;
use App\Support\FinancialConfigurationKind;
use App\Support\FinancialConfigurationVersion;
use Modules\Finance\Models\InvoiceTaxPolicyVersion;

final class InvoiceTaxConfigurationReviewController extends FinancialConfigurationReviewController
{
    protected function kind(): FinancialConfigurationKind
    {
        return FinancialConfigurationKind::Tax;
    }

    protected function version(int $organizationId, int $entityId, int $versionId): ?FinancialConfigurationVersion
    {
        $source = InvoiceTaxPolicyVersion::query()->ofEntity($organizationId, $entityId)->whereKey($versionId)->first();

        return $source === null ? null : new FinancialConfigurationVersion(
            $source->recorded_by, $source->provenance, $source->source_reference, $source->effective_from->toDateString(),
            $source->effective_to?->toDateString(), ['treatment' => $source->treatment, 'rate' => $source->rate],
        );
    }
}
