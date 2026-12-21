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
 * @property int $vacancy_id
 * @property int $candidate_id
 * @property int $stage_id
 * @property int|null $cv_id
 * @property Carbon $applied_at
 * @property string|null $outcome
 * @property int|null $decision_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property string|null $source
 * @property string|null $experience
 * @property string|null $portfolio
 * @property string|null $decision_note
 * @property string|null $message
 */
#[Fillable(['organization_id', 'vacancy_id', 'candidate_id', 'stage_id', 'cv_id', 'applied_at', 'outcome', 'decision_id', 'source', 'experience', 'portfolio', 'decision_note', 'message'])]
class Application extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['applied_at' => 'datetime'];
    }

    /** @return BelongsTo<Vacancy, $this> */
    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(Vacancy::class);
    }

    /** @return BelongsTo<Candidate, $this> */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    /** @return BelongsTo<HiringStage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(HiringStage::class, 'stage_id');
    }

    /** @return HasMany<Interview, $this> */
    public function interviews(): HasMany
    {
        return $this->hasMany(Interview::class);
    }

    /** @return HasMany<JobOffer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(JobOffer::class);
    }
}
