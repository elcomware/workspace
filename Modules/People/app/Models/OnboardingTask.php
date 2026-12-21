<?php

namespace Modules\People\Models;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $plan_id
 * @property int $owner_id
 * @property string $title
 * @property Carbon $due_on
 * @property Carbon|null $completed_at
 * @property int|null $evidence_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property string $status
 * @property string|null $note
 * @property int|null $completed_by_id
 */
#[Fillable(['organization_id', 'plan_id', 'owner_id', 'title', 'due_on', 'completed_at', 'evidence_id', 'status', 'note', 'completed_by_id'])]
class OnboardingTask extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['due_on' => 'date', 'completed_at' => 'datetime'];
    }

    /** @return BelongsTo<OnboardingPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(OnboardingPlan::class, 'plan_id');
    }

    /** @return BelongsTo<Membership, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'owner_id');
    }
}
