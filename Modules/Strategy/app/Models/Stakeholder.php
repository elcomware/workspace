<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property string $kind
 * @property int $power
 * @property int $interest_level
 * @property string|null $engagement_strategy
 * @property int|null $owner_id
 * @property string|null $notes
 * @property Carbon|null $archived_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'name', 'kind', 'power', 'interest_level', 'engagement_strategy', 'owner_id', 'notes', 'archived_at'])]
class Stakeholder extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'power' => 'integer',
            'interest_level' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    /** @return HasMany<StakeholderInterest, $this> */
    public function interests(): HasMany
    {
        return $this->hasMany(StakeholderInterest::class);
    }
}
