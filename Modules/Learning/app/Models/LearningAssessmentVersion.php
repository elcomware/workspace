<?php

namespace Modules\Learning\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $assessment_id
 * @property int $release_id
 * @property int $lesson_node_id
 * @property int $revision
 * @property array<string,mixed> $definition
 */
final class LearningAssessmentVersion extends Model
{
    protected $fillable = ['organization_id', 'assessment_id', 'release_id', 'lesson_node_id', 'revision', 'definition'];

    protected function casts(): array
    {
        return ['definition' => 'array'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Published assessment versions are immutable.'));
        self::deleting(fn () => throw new \LogicException('Published assessment versions are retained.'));
    }
}
