<?php

namespace Modules\Learning\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $release_id
 * @property int $course_node_id
 * @property string $public_key
 * @property string $title
 * @property string $locale
 * @property string $mode
 * @property string $state
 * @property int|null $lesson_count
 * @property int|null $capacity
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 */
final class LearningOffering extends Model
{
    protected $fillable = ['organization_id', 'release_id', 'course_node_id', 'public_key', 'locale', 'title', 'mode', 'state', 'lesson_count', 'capacity', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'capacity' => 'integer'];
    }
}
