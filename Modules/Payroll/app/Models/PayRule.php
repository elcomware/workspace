<?php

namespace Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $component_id
 * @property string $jurisdiction
 * @property Carbon $starts
 * @property Carbon|null $ends
 * @property array<string, mixed> $expression
 * @property int $approved_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'component_id', 'jurisdiction', 'starts', 'ends', 'expression', 'approved_by'])]
class PayRule extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts' => 'date', 'ends' => 'date', 'expression' => 'array'];
    }

    /** @return BelongsTo<PayComponent, $this> */
    public function component(): BelongsTo
    {
        return $this->belongsTo(PayComponent::class, 'component_id');
    }
}
