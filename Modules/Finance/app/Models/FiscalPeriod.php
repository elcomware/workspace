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
 * @property Carbon $starts
 * @property Carbon $ends
 * @property string $status
 * @property int|null $closed_by
 * @property Carbon|null $closed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'legal_entity_id', 'starts', 'ends', 'status', 'closed_by', 'closed_at'])]
class FiscalPeriod extends Model
{
    use BelongsToLegalEntity;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts' => 'date', 'ends' => 'date', 'closed_at' => 'datetime'];
    }
}
