<?php

namespace Modules\Performance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $goal_id
 * @property int|null $file_id
 * @property int $submitted_by
 * @property string|null $comment
 * @property string|null $reference
 * @property bool $shared
 * @property string|null $attachment_path
 * @property string|null $attachment_name
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'goal_id', 'file_id', 'submitted_by', 'comment', 'reference', 'shared', 'attachment_path', 'attachment_name'])]

class GoalEvidence extends Model
{
    protected $table = 'goal_evidence';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['shared' => 'boolean'];
    }

    /** @return BelongsTo<EmployeeGoal, $this> */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(EmployeeGoal::class, 'goal_id');
    }
}
