<?php

namespace Modules\People\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $employee_id
 * @property int $leave_type_id
 * @property Carbon $starts
 * @property Carbon $ends
 * @property string $days
 * @property int $approval_id
 * @property int|null $letter_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property string|null $reason
 */
#[Fillable(['organization_id', 'employee_id', 'leave_type_id', 'starts', 'ends', 'days', 'approval_id', 'letter_id', 'reason'])]
class LeaveRequest extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts' => 'date', 'ends' => 'date', 'days' => 'decimal:6'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<LeaveType, $this> */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }
}
