<?php

namespace Modules\People\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $stage_id
 * @property string $name
 * @property string $weight
 * @property string $max_score
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'stage_id', 'name', 'weight', 'max_score'])]
class Criterion extends Model
{
    protected $table = 'criteria';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['weight' => 'decimal:4', 'max_score' => 'decimal:6'];
    }

    /** @return BelongsTo<HiringStage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(HiringStage::class, 'stage_id');
    }
}
