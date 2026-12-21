<?php

namespace Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property string|null $reference
 * @property int $run_id
 * @property int $contract_id
 * @property string $gross
 * @property string $deductions
 * @property string $net
 * @property int|null $pdf_id
 * @property string $status
 * @property string $bonus
 * @property string $employer_cost
 * @property string|null $notes
 * @property string|null $comment
 * @property int|null $prepared_by
 * @property int|null $decided_by
 * @property Carbon|null $approved_on
 * @property Carbon|null $paid_on
 * @property string|null $payment_reference
 * @property list<array{by: int, at: string, status: string, note: string}>|null $trail
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'reference', 'run_id', 'contract_id', 'gross', 'deductions', 'net', 'pdf_id', 'status', 'bonus', 'employer_cost', 'notes', 'comment', 'prepared_by', 'decided_by', 'approved_on', 'paid_on', 'payment_reference', 'trail'])]
class Payslip extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['gross' => 'decimal:4', 'deductions' => 'decimal:4', 'net' => 'decimal:4', 'bonus' => 'decimal:4', 'employer_cost' => 'decimal:4', 'approved_on' => 'date', 'paid_on' => 'date', 'trail' => 'array'];
    }

    /** @return BelongsTo<PayRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(PayRun::class, 'run_id');
    }

    /** @return HasMany<PayslipLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PayslipLine::class);
    }
}
