<?php

namespace Modules\Delivery\Models;

use App\Models\Membership;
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
 * @property int|null $phase_id
 * @property int|null $sprint_id
 * @property int $column_id
 * @property int|null $parent_id
 * @property string $title
 * @property string|null $description
 * @property int|null $assignee_id
 * @property int $priority
 * @property int|null $points
 * @property Carbon|null $starts
 * @property Carbon|null $ends
 * @property int $position
 * @property string|null $blocked
 * @property Carbon|null $done_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id',
    'project_id',
    'phase_id',
    'sprint_id',
    'column_id',
    'parent_id',
    'title',
    'description',
    'assignee_id',
    'priority',
    'points',
    'starts',
    'ends',
    'position',
    'done_at',
    'blocked',
])]
class Task extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'work_details' => 'array',
            'priority' => 'integer',
            'points' => 'integer',
            'starts' => 'date',
            'ends' => 'date',
            'position' => 'integer',
            'done_at' => 'datetime',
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

    /** @return BelongsTo<ProjectPhase, $this> */
    public function phase(): BelongsTo
    {
        return $this->belongsTo(ProjectPhase::class, 'phase_id');
    }

    /** @return BelongsTo<Sprint, $this> */
    public function sprint(): BelongsTo
    {
        return $this->belongsTo(Sprint::class);
    }

    /** @return BelongsTo<BoardColumn, $this> */
    public function column(): BelongsTo
    {
        return $this->belongsTo(BoardColumn::class, 'column_id');
    }

    /** @return BelongsTo<Membership, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'assignee_id');
    }

    /** @return HasMany<TaskDependency, $this> */
    public function dependencies(): HasMany
    {
        return $this->hasMany(TaskDependency::class, 'task_id');
    }

    /** @return HasMany<TimeEntry, $this> */
    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }
}
