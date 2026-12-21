<?php

namespace Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $employee_id
 * @property int $component_id
 * @property string $amount
 * @property string $currency
 * @property Carbon $starts
 * @property Carbon|null $ends
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'employee_id', 'component_id', 'amount', 'currency', 'starts', 'ends'])]
class EmployeeBenefit extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'starts' => 'date', 'ends' => 'date'];
    }

    /** @return BelongsTo<PayComponent, $this> */
    public function component(): BelongsTo
    {
        return $this->belongsTo(PayComponent::class, 'component_id');
    }
}
