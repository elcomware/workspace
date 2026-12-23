<?php

namespace Modules\Performance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property int $version
 * @property int $policy_id
 * @property int|null $predecessor_id
 * @property array<string,mixed> $evidence
 * @property array<string,mixed> $scoring
 */
#[Fillable(['organization_id', 'target_id', 'cycle_id', 'launch_id', 'template_version_id', 'policy_id', 'predecessor_id', 'moderated_by', 'version', 'evidence', 'scoring', 'reason', 'moderated_at'])]
final class QuestionnaireModerationSnapshot extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['version' => 'integer', 'policy_id' => 'integer', 'predecessor_id' => 'integer', 'evidence' => 'array', 'scoring' => 'array', 'moderated_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Moderation snapshots are immutable.'));
        self::deleting(static fn () => throw new LogicException('Moderation snapshots are immutable.'));
    }
}
