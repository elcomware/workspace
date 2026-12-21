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
 * @property int $interview_id
 * @property int $criterion_id
 * @property int $reviewer_id
 * @property string $score
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'interview_id', 'criterion_id', 'reviewer_id', 'score', 'notes'])]
class InterviewScore extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['score' => 'decimal:6'];
    }

    /** @return BelongsTo<Interview, $this> */
    public function interview(): BelongsTo
    {
        return $this->belongsTo(Interview::class);
    }

    /** @return BelongsTo<Criterion, $this> */
    public function criterion(): BelongsTo
    {
        return $this->belongsTo(Criterion::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'reviewer_id');
    }
}
