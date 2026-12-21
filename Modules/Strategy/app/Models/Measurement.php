<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $indicator_id
 * @property Carbon $period_end
 * @property string $actual
 * @property int $recorded_by
 * @property Carbon $recorded_at
 * @property int|null $evidence_id
 * @property string|null $note
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'indicator_id', 'period_end', 'actual', 'recorded_by', 'recorded_at', 'evidence_id', 'note'])]
class Measurement extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['period_end' => 'date', 'actual' => 'decimal:6', 'recorded_at' => 'datetime'];
    }

    /** @return BelongsTo<Indicator, $this> */
    public function indicator(): BelongsTo
    {
        return $this->belongsTo(Indicator::class);
    }
}
