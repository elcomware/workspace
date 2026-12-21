<?php

namespace Modules\Jurisdictions\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $pack_code
 * @property string $code
 * @property string $name
 * @property string $kind
 * @property string|null $rate
 * @property Carbon|null $effective_from
 * @property Carbon|null $effective_to
 * @property string|null $source
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['pack_code', 'code', 'name', 'kind', 'rate', 'effective_from', 'effective_to', 'source'])]
class JurisdictionTaxRate extends Model
{
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:4',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }
}
