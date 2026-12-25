<?php

namespace Modules\Learning\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $attempt_id
 * @property int $revision
 * @property int $corrected_by
 * @property array<string,mixed> $marks
 * @property int $score
 * @property bool|null $passed
 * @property string $feedback
 * @property string $reason
 * @property Carbon $created_at
 */
final class LearningGradeCorrection extends Model
{
    protected $fillable = ['organization_id', 'attempt_id', 'revision', 'corrected_by', 'marks', 'score', 'passed', 'feedback', 'reason'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Grade corrections are immutable.'));
        self::deleting(fn () => throw new \LogicException('Grade corrections are retained.'));
    }

    protected function casts(): array
    {
        return ['revision' => 'integer', 'marks' => 'array', 'score' => 'integer', 'passed' => 'boolean'];
    }
}
