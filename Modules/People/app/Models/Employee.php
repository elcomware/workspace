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
 * @property int|null $member_id
 * @property int|null $hire_offer_id
 * @property string $staff_no
 * @property string $legal_name
 * @property int|null $manager_id
 * @property int $location_id
 * @property Carbon $hired_on
 * @property Carbon|null $left_on
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'member_id', 'hire_offer_id', 'staff_no', 'legal_name', 'manager_id', 'location_id', 'hired_on', 'left_on'])]
class Employee extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['hired_on' => 'date', 'left_on' => 'date'];
    }

    /** @return BelongsTo<Membership, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'member_id');
    }

    /** @return BelongsTo<JobOffer, $this> */
    public function hireOffer(): BelongsTo
    {
        return $this->belongsTo(JobOffer::class, 'hire_offer_id');
    }

    /** @return BelongsTo<Employee, $this> */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id');
    }

    /** @return HasMany<EmploymentContract, $this> */
    public function contracts(): HasMany
    {
        return $this->hasMany(EmploymentContract::class)->orderByDesc('starts');
    }

    /** @return HasMany<OnboardingPlan, $this> */
    public function onboardingPlans(): HasMany
    {
        return $this->hasMany(OnboardingPlan::class);
    }
}
