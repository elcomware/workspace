<?php

namespace Modules\People\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $application_id
 * @property int $stage_id
 * @property Carbon $scheduled_at
 * @property string $status
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'application_id', 'stage_id', 'scheduled_at', 'status', 'notes'])]
class Interview extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime'];
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<HiringStage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(HiringStage::class, 'stage_id');
    }

    /** @return HasMany<InterviewScore, $this> */
    public function scores(): HasMany
    {
        return $this->hasMany(InterviewScore::class);
    }
}
