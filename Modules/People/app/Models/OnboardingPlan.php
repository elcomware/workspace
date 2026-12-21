<?php

namespace Modules\People\Models;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $employee_id
 * @property int $owner_id
 * @property Carbon $starts
 * @property Carbon|null $ends
 * @property string $status
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'employee_id', 'owner_id', 'starts', 'ends', 'status'])]
class OnboardingPlan extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts' => 'date', 'ends' => 'date'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'owner_id');
    }

    /** @return HasMany<OnboardingTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(OnboardingTask::class, 'plan_id')->orderBy('due_on');
    }
}
