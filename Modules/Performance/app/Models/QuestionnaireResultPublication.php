<?php

namespace Modules\Performance\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property int $version
 * @property int $moderation_snapshot_id
 * @property int|null $predecessor_id
 * @property int|null $audience_membership_id
 * @property int|null $subject_membership_id
 * @property array<string,mixed> $result
 * @property CarbonImmutable $published_at
 */
#[Fillable(['organization_id', 'target_id', 'moderation_snapshot_id', 'predecessor_id', 'published_by', 'audience_membership_id', 'subject_membership_id', 'version', 'result', 'reason', 'published_at'])]
final class QuestionnaireResultPublication extends Model
{
    public $timestamps = false;

    protected $hidden = ['reason', 'audience_membership_id', 'subject_membership_id', 'published_by'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'moderation_snapshot_id' => 'integer', 'predecessor_id' => 'integer', 'audience_membership_id' => 'integer', 'subject_membership_id' => 'integer', 'result' => 'array', 'published_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Questionnaire result publications are immutable.'));
        self::deleting(static fn () => throw new LogicException('Questionnaire result publications are immutable.'));
    }
}
