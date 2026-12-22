<?php

namespace Modules\Payroll\Services;

use App\Contracts\People\EmploymentTerm;
use App\Support\FinancialConfigurationVersion;
use Modules\Payroll\Models\PayrollEstimateEmployer;
use Modules\Payroll\Models\PayrollEstimateParameterVersion;

final class PayrollReviewedVersions
{
    public static function employer(PayrollEstimateEmployer $assertion, EmploymentTerm $term): ?FinancialConfigurationVersion
    {
        $key = config('app.key');
        if (! is_string($key) || $term->basePayExact === null || $term->frequency === '') {
            return null;
        }
        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7), true);
        }
        if (! is_string($key) || strlen($key) < 32) {
            return null;
        }
        // Scope the commitment to this exact assertion; a bare salary digest
        // would allow someone with the snapshot to guess common pay amounts.
        $commitment = hash_hmac('sha256', json_encode([
            $assertion->organization_id, $assertion->legal_entity_id, $assertion->id, $term->contractId,
            $term->basePayExact, $term->frequency,
        ], JSON_THROW_ON_ERROR), hash_hkdf('sha256', $key, 32, 'elcomware/payroll/employer-terms/v1'));

        return new FinancialConfigurationVersion(
            $assertion->recorded_by, $assertion->provenance, hash('sha256', $assertion->source_reference), $assertion->effective_from->toDateString(),
            $assertion->effective_to?->toDateString(), [
                'contractId' => (string) $term->contractId, 'starts' => $term->starts, 'ends' => $term->ends ?? '',
                'currency' => $term->currency, 'termCommitment' => $commitment,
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
