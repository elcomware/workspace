<?php

namespace Modules\Delivery\Models;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $account_id
 * @property int|null $contract_id
 * @property string $code
 * @property string $name
 * @property int $manager_id
 * @property string $status
 * @property Carbon $starts
 * @property Carbon|null $ends
 * @property string $currency
 * @property string $stage
 * @property string|null $description
 * @property bool $client_access
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id',
    'account_id',
    'contract_id',
    'code',
    'name',
    'manager_id',
    'status',
    'starts',
    'ends',
    'currency',
    'stage',
    'description',
    'client_access',
])]
class Project extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts' => 'date', 'ends' => 'date', 'client_access' => 'boolean'];
    }

    /** @return BelongsTo<Membership, $this> */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'manager_id');
    }

    /** @return HasMany<ProjectMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    /** @return HasMany<ProjectBaseline, $this> */
    public function baselines(): HasMany
    {
        return $this->hasMany(ProjectBaseline::class)->orderByDesc('revision');
    }

    /** @return HasMany<ProjectPhase, $this> */
    public function phases(): HasMany
    {
        return $this->hasMany(ProjectPhase::class)->orderBy('position');
    }

    /** @return HasMany<Sprint, $this> */
    public function sprints(): HasMany
    {
        return $this->hasMany(Sprint::class)->orderBy('number');
    }

    /** @return HasMany<BoardColumn, $this> */
    public function columns(): HasMany
    {
        return $this->hasMany(BoardColumn::class)->orderBy('position');
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class)->orderBy('position');
    }

    /** @return HasMany<ProjectRisk, $this> */
    public function risks(): HasMany
    {
        return $this->hasMany(ProjectRisk::class)->orderByDesc('id');
    }

    /** @return HasMany<ChangeRequest, $this> */
    public function changeRequests(): HasMany
    {
        return $this->hasMany(ChangeRequest::class)->orderByDesc('id');
    }

    /** @return HasMany<Deliverable, $this> */
    public function deliverables(): HasMany
    {
        return $this->hasMany(Deliverable::class)->orderBy('due_on');
    }
}
