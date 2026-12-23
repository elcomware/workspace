<?php

namespace Modules\Performance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property int $version
 * @property int|null $predecessor_id
 * @property array<string,mixed> $definition
 */
#[Fillable(['organization_id', 'cycle_id', 'template_version_id', 'predecessor_id', 'published_by', 'version', 'definition', 'reason', 'published_at'])]
final class QuestionnaireScoringPolicy extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['definition' => 'array', 'version' => 'integer', 'predecessor_id' => 'integer', 'published_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Published scoring policies are immutable.'));
        self::deleting(static fn () => throw new LogicException('Published scoring policies are immutable.'));
    }
}
