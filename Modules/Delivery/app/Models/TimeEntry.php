<?php

namespace Modules\Delivery\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $task_id
 * @property int $member_id
 * @property Carbon $worked_on
 * @property int $minutes
 * @property bool $billable
 * @property int|null $approval_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'task_id', 'member_id', 'worked_on', 'minutes', 'billable', 'approval_id'])]
class TimeEntry extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'worked_on' => 'date',
            'minutes' => 'integer',
            'billable' => 'boolean',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'member_id');
    }
}
