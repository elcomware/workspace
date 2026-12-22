<?php

namespace Modules\Payroll\Services;

use App\Contracts\People\EmploymentTerm;
use App\Support\FinancialConfigurationVersion;
use Modules\Payroll\Models\PayrollEstimateEmployer;
use Modules\Payroll\Models\PayrollEstimateParameterVersion;

final class PayrollReviewedVersions
{
    public static function employer(PayrollEstimateEmployer $assertion, EmploymentTerm $term): FinancialConfigurationVersion
    {
        return new FinancialConfigurationVersion(
            $assertion->recorded_by, $assertion->provenance, hash('sha256', $assertion->source_reference), $assertion->effective_from->toDateString(),
            $assertion->effective_to?->toDateString(), [
                'contractId' => (string) $term->contractId, 'starts' => $term->starts, 'ends' => $term->ends ?? '',
                'currency' => $term->currency,
            ],
        );
    }

    public static function parameter(PayrollEstimateParameterVersion $source): FinancialConfigurationVersion
    {
        return new FinancialConfigurationVersion(
            $source->recorded_by, $source->provenance, $source->source_reference, $source->effective_from->toDateString(),
            $source->effective_to?->toDateString(), ['code' => $source->code, 'label' => $source->label, 'method' => $source->method, 'value' => $source->value, 'currency' => $source->currency],
        );
    }
}
