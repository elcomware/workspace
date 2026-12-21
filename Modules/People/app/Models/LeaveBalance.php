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
 * @property int $year
 * @property string $granted
 * @property string $carried
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'employee_id', 'leave_type_id', 'year', 'granted', 'carried'])]
class LeaveBalance extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['year' => 'integer', 'granted' => 'decimal:6', 'carried' => 'decimal:6'];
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
