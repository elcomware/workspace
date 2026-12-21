<?php

namespace Modules\Sales\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $opportunity_id
 * @property int $stage_id
 * @property int $changed_by
 * @property Carbon $entered_at
 * @property Carbon|null $exited_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id',
    'opportunity_id',
    'stage_id',
    'changed_by',
    'entered_at',
    'exited_at',
])]
class StageHistory extends Model
{
    protected $table = 'stage_history';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'entered_at' => 'datetime',
            'exited_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Opportunity, $this> */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    /** @return BelongsTo<PipelineStage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'stage_id');
    }

    /** @return BelongsTo<Membership, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'changed_by');
    }
}
