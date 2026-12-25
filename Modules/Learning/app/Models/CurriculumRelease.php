<?php

namespace Modules\Learning\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $root_node_id
 * @property int $revision
 * @property list<string> $locales
 * @property list<array<string, mixed>> $snapshot
 */
final class CurriculumRelease extends Model
{
    protected $table = 'learning_curriculum_releases';

    protected $fillable = ['organization_id', 'root_node_id', 'revision', 'locales', 'snapshot'];

    protected function casts(): array
    {
        return ['locales' => 'array', 'snapshot' => 'array'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('A published curriculum release is immutable.'));
        self::deleting(fn () => throw new \LogicException('A published curriculum release is retained.'));
    }
}
