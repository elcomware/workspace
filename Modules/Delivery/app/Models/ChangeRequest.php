<?php

namespace Modules\Delivery\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $project_id
 * @property int $raised_by
 * @property string $details
 * @property string $cost_delta
 * @property int $days_delta
 * @property int $approval_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'project_id', 'raised_by', 'details', 'cost_delta', 'days_delta', 'approval_id'])]
class ChangeRequest extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cost_delta' => 'decimal:4',
            'days_delta' => 'integer',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function raiser(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'raised_by');
    }
}
