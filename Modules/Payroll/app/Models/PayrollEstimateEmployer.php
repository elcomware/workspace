<?php

namespace Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A setup assertion for development previews, not the legal employer on a contract.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $employment_contract_id
 * @property int $legal_entity_id
 * @property int $recorded_by
 * @property string $provenance
 * @property string $source_reference
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 * @property Carbon $recorded_at
 */
#[Fillable([
    'organization_id', 'employment_contract_id', 'legal_entity_id', 'recorded_by', 'provenance',
    'source_reference', 'effective_from', 'effective_to', 'recorded_at',
])]
final class PayrollEstimateEmployer extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['effective_from' => 'date', 'effective_to' => 'date', 'recorded_at' => 'datetime'];
    }
}
