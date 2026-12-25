<?php

namespace Modules\Learning\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $offering_id
 * @property array<string,string> $titles
 * @property Carbon $local_day
 * @property string $timezone
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string $mode
 * @property string|null $location
 * @property string|null $join_url
 * @property string $state
 * @property int|null $instructor_id
 * @property int $revision
 */
final class LearningSession extends Model
{
    protected $fillable = ['organization_id', 'offering_id', 'titles', 'local_day', 'timezone', 'starts_at', 'ends_at', 'mode', 'location', 'join_url', 'state', 'revision', 'created_by', 'instructor_id', 'cancelled_by', 'cancellation_reason'];

    protected function casts(): array
    {
        return ['titles' => 'array', 'local_day' => 'date', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'revision' => 'integer'];
    }
}
