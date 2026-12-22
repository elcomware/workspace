<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Finance\Models\Concerns\BelongsToLegalEntity;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $legal_entity_id
 * @property int $invoice_id
 * @property int $policy_version_id
 * @property int $recorded_by
 * @property Carbon $assessment_date
 * @property string $currency
 * @property string $treatment
 * @property string $rate
 * @property string $provenance
 * @property string $net
 * @property string $estimated_tax
 * @property string $gross
 * @property string $line_fingerprint
 * @property Carbon $recorded_at
 */
#[Fillable([
    'organization_id', 'legal_entity_id', 'invoice_id', 'policy_version_id', 'recorded_by', 'assessment_date',
    'currency', 'treatment', 'rate', 'provenance', 'net', 'estimated_tax', 'gross', 'line_fingerprint', 'recorded_at',
])]
final class InvoiceTaxEstimate extends Model
{
    use BelongsToLegalEntity;

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['assessment_date' => 'date', 'recorded_at' => 'datetime', 'rate' => 'decimal:4', 'net' => 'decimal:4', 'estimated_tax' => 'decimal:4', 'gross' => 'decimal:4'];
    }
}
