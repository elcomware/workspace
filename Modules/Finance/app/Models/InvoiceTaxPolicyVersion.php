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
 * @property int $recorded_by
 * @property string $treatment
 * @property string $rate
 * @property string $provenance
 * @property string $source_reference
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 * @property Carbon $recorded_at
 */
#[Fillable([
    'organization_id', 'legal_entity_id', 'recorded_by', 'treatment', 'rate',
    'provenance', 'source_reference', 'effective_from', 'effective_to', 'recorded_at',
])]
final class InvoiceTaxPolicyVersion extends Model
{
    use BelongsToLegalEntity;

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['rate' => 'decimal:4', 'effective_from' => 'date', 'effective_to' => 'date', 'recorded_at' => 'datetime'];
    }
}
