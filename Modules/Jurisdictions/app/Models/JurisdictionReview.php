<?php

namespace Modules\Jurisdictions\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $legal_entity_id
 * @property int $recorded_by
 * @property string $pack_code
 * @property string $reference_version
 * @property string|null $reference_source
 * @property string $source_reference
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 * @property Carbon $recorded_at
 */
#[Fillable([
    'organization_id', 'legal_entity_id', 'recorded_by', 'pack_code', 'reference_version', 'reference_source',
    'source_reference', 'effective_from', 'effective_to', 'recorded_at',
])]
final class JurisdictionReview extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['effective_from' => 'date', 'effective_to' => 'date', 'recorded_at' => 'datetime'];
    }
}
