<?php

namespace Modules\Learning\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $grant_id
 * @property int $release_id
 * @property int $user_id
 * @property int $policy_id
 * @property int $recorded_by
 * @property string $reference
 * @property string $locale
 * @property string $issuer_name
 * @property string $learner_name
 * @property string $course_title
 * @property array<string,mixed> $evidence
 * @property Carbon $recorded_at
 */
final class LearningCompletionRecord extends Model
{
    protected $fillable = ['organization_id', 'grant_id', 'release_id', 'user_id', 'policy_id', 'recorded_by', 'reference', 'locale', 'issuer_name', 'learner_name', 'course_title', 'evidence', 'recorded_at'];

    protected function casts(): array
    {
        return ['evidence' => 'array', 'recorded_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Completion records are immutable.'));
        self::deleting(fn () => throw new \LogicException('Completion records are retained.'));
    }
}
