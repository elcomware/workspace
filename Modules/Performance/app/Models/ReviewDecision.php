<?php

namespace Modules\Performance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $appraisal_id
 * @property int $decided_by
 * @property string|null $previous_score
 * @property string $new_score
 * @property string $reason
 * @property int|null $evidence_id
 * @property string|null $bonus
 * @property string|null $currency
 * @property string|null $development_plan
 * @property int|null $letter_id
 * @property Carbon $decided_at
 * @property int|null $level
 * @property string|null $leave_days
 * @property string|null $reference
 * @property string|null $message
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id', 'appraisal_id', 'decided_by', 'previous_score', 'new_score',
    'reason', 'evidence_id', 'bonus', 'currency', 'development_plan', 'letter_id', 'decided_at',
    'level', 'leave_days', 'reference', 'message',
])]
class ReviewDecision extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'previous_score' => 'decimal:6',
            'new_score' => 'decimal:6',
            'bonus' => 'decimal:4',
            'leave_days' => 'decimal:1',
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Appraisal, $this> */
    public function appraisal(): BelongsTo
    {
        return $this->belongsTo(Appraisal::class);
    }
}
