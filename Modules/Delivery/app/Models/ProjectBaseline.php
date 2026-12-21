<?php

namespace Modules\Delivery\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $project_id
 * @property int $revision
 * @property string $budget
 * @property Carbon $target_finish
 * @property string $quality_target
 * @property int|null $approval_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id',
    'project_id',
    'revision',
    'budget',
    'target_finish',
    'quality_target',
    'approval_id',
])]
class ProjectBaseline extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'budget' => 'decimal:4',
            'target_finish' => 'date',
            'quality_target' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return HasMany<ProjectForecast, $this> */
    public function forecasts(): HasMany
    {
        return $this->hasMany(ProjectForecast::class, 'baseline_id')->orderByDesc('measured_on');
    }
}
