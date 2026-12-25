<?php

namespace Modules\Learning\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $offering_id
 * @property int $release_id
 * @property int $registration_id
 * @property int $user_id
 * @property string $state
 * @property Carbon $starts_at
 * @property Carbon|null $ends_at
 */
final class LearningGrant extends Model
{
    protected $fillable = ['organization_id', 'offering_id', 'release_id', 'registration_id', 'user_id', 'state', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }
}
