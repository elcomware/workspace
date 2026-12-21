<?php

namespace Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $payslip_id
 * @property int $component_id
 * @property int|null $rule_id
 * @property string $amount
 * @property string|null $base
 * @property string|null $rate
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'payslip_id', 'component_id', 'rule_id', 'amount', 'base', 'rate'])]
class PayslipLine extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'base' => 'decimal:4', 'rate' => 'decimal:6'];
    }

    /** @return BelongsTo<Payslip, $this> */
    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class);
    }

    /** @return BelongsTo<PayComponent, $this> */
    public function component(): BelongsTo
    {
        return $this->belongsTo(PayComponent::class, 'component_id');
    }

    /** @return BelongsTo<PayRule, $this> */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(PayRule::class, 'rule_id');
    }
}
