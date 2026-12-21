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
 * @property string $name
 * @property int $position
 * @property Carbon $starts
 * @property Carbon|null $ends
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'project_id', 'name', 'position', 'starts', 'ends'])]
class ProjectPhase extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'starts' => 'date',
            'ends' => 'date',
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

    /** @return HasMany<ControlReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(ControlReview::class, 'phase_id');
    }
}
