<?php

namespace Modules\Delivery\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property array<string,mixed>|null $work_details
 * @property int $id
 * @property int $organization_id
 * @property int $project_id
 * @property int $number
 * @property string $goal
 * @property string|null $name
 * @property Carbon $starts
 * @property Carbon $ends
 * @property string $status
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'project_id', 'number', 'goal', 'name', 'starts', 'ends', 'status'])]
class Sprint extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'work_details' => 'array',
            'number' => 'integer',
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

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}
