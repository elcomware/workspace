<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $key_result_id
 * @property int $recorded_by
 * @property Carbon $observed_on
 * @property string $value
 * @property int $confidence
 * @property string|null $comment
 * @property int|null $evidence_asset_id
 * @property string|null $evidence_title
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id', 'key_result_id', 'recorded_by', 'observed_on',
    'value', 'confidence', 'comment', 'evidence_asset_id', 'evidence_title',
])]
class KeyResultCheckin extends Model
{
    protected $table = 'key_result_checkins';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'observed_on' => 'date',
            'value' => 'decimal:6',
            'confidence' => 'integer',
        ];
    }

    /** @return BelongsTo<KeyResult, $this> */
    public function keyResult(): BelongsTo
    {
        return $this->belongsTo(KeyResult::class);
    }
}
