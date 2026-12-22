<?php

namespace Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $legal_entity_id
 * @property int $recorded_by
 * @property string $code
 * @property string $label
 * @property string $method
 * @property string $value
 * @property string $currency
 * @property string $provenance
 * @property string $source_reference
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 * @property Carbon $recorded_at
 */
#[Fillable([
    'organization_id', 'legal_entity_id', 'recorded_by', 'code', 'label', 'method', 'value', 'currency',
    'provenance', 'source_reference', 'effective_from', 'effective_to', 'recorded_at',
])]
final class PayrollEstimateParameterVersion extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['value' => 'decimal:4', 'effective_from' => 'date', 'effective_to' => 'date', 'recorded_at' => 'datetime'];
    }
}
