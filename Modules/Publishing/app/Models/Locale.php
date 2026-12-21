<?php

namespace Modules\Publishing\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $tag
 * @property string $direction
 * @property string $currency
 * @property string $timezone
 * @property string $decimal_mark
 * @property string $group_mark
 * @property int $precision_digits
 * @property string $date_pattern
 * @property string $percent_pattern
 * @property int|null $fallback_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id',
    'tag',
    'direction',
    'currency',
    'timezone',
    'decimal_mark',
    'group_mark',
    'precision_digits',
    'date_pattern',
    'percent_pattern',
    'fallback_id',
])]
class Locale extends Model
{
    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Locale, $this> */
    public function fallback(): BelongsTo
    {
        return $this->belongsTo(self::class, 'fallback_id');
    }
}
