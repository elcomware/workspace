<?php

namespace Modules\Delivery\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $baseline_id
 * @property Carbon $measured_on
 * @property string $estimated_cost
 * @property Carbon $estimated_finish
 * @property string $quality_score
 * @property string $explanation
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id',
    'baseline_id',
    'measured_on',
    'estimated_cost',
    'estimated_finish',
    'quality_score',
    'explanation',
])]
class ProjectForecast extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'measured_on' => 'date',
            'estimated_cost' => 'decimal:4',
            'estimated_finish' => 'date',
            'quality_score' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<ProjectBaseline, $this> */
    public function baseline(): BelongsTo
    {
        return $this->belongsTo(ProjectBaseline::class, 'baseline_id');
    }
}
