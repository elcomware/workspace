<?php

namespace Modules\Access\Models;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An action a business unit plans against an annual objective.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $unit_id
 * @property int $year
 * @property int|null $indicator_id
 * @property int|null $project_id
 * @property string $kind
 * @property string $title
 * @property int $owner_id
 * @property int $reviewer_id
 * @property Carbon $due_on
 * @property string $metric
 * @property string $target
 * @property string $actual
 * @property int $budget
 * @property string $note
 * @property string|null $evidence
 * @property string|null $review_note
 * @property string $status
 * @property list<array{at: string, by: int, status: string, note: string}> $trail
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id', 'unit_id', 'year', 'indicator_id', 'project_id', 'kind', 'title', 'owner_id',
    'reviewer_id', 'due_on', 'metric', 'target', 'actual', 'budget', 'note', 'evidence', 'review_note',
    'status', 'trail',
])]
class UnitAction extends Model
{
    public const array STATUSES = ['Planned', 'In progress', 'For review', 'Changes needed', 'Approved', 'Complete'];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'due_on' => 'date',
            'target' => 'decimal:4',
            'actual' => 'decimal:4',
            'budget' => 'integer',
            'trail' => 'array',
        ];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'owner_id');
    }
}
