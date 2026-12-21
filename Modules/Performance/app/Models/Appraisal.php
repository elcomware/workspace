<?php

namespace Modules\Performance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $cycle_id
 * @property int $employee_id
 * @property int $manager_id
 * @property string $status
 * @property string|null $final_score
 * @property int|null $band_id
 * @property int|null $approval_id
 * @property int|null $peer_id
 * @property string $phase
 * @property Carbon|null $deadline
 * @property list<string>|null $labels
 * @property int|null $opened_by
 * @property Carbon|null $acknowledged_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'cycle_id', 'employee_id', 'manager_id', 'status', 'final_score', 'band_id', 'approval_id', 'peer_id', 'phase', 'deadline', 'labels', 'opened_by', 'acknowledged_at'])]
class Appraisal extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['final_score' => 'decimal:6', 'deadline' => 'date', 'labels' => 'array', 'acknowledged_at' => 'datetime'];
    }

    /** @return BelongsTo<ReviewCycle, $this> */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(ReviewCycle::class, 'cycle_id');
    }

    /** @return BelongsTo<RatingBand, $this> */
    public function band(): BelongsTo
    {
        return $this->belongsTo(RatingBand::class, 'band_id');
    }

    /** @return HasMany<EmployeeGoal, $this> */
    public function goals(): HasMany
    {
        return $this->hasMany(EmployeeGoal::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<Evaluation, $this> */
    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class);
    }

    /** @return HasMany<ReviewDecision, $this> */
    public function decisions(): HasMany
    {
        return $this->hasMany(ReviewDecision::class)->orderByDesc('decided_at');
    }
}
