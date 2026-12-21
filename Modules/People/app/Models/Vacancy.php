<?php

namespace Modules\People\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $position_id
 * @property int $owner_id
 * @property Carbon $opens_at
 * @property Carbon|null $closes_at
 * @property string $status
 * @property int|null $publication_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property int|null $location_id
 */
#[Fillable(['organization_id', 'position_id', 'owner_id', 'opens_at', 'closes_at', 'status', 'publication_id', 'location_id'])]
class Vacancy extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['opens_at' => 'datetime', 'closes_at' => 'datetime'];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Position, $this> */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'owner_id');
    }

    /** @return HasMany<HiringStage, $this> */
    public function stages(): HasMany
    {
        return $this->hasMany(HiringStage::class)->orderBy('position');
    }

    /** @return HasMany<Application, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }
}
