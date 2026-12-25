<?php

namespace Modules\Learning\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $release_id
 * @property int $lesson_node_id
 * @property int $revision
 * @property string $title
 * @property string $kind
 * @property string $state
 * @property array<string,mixed> $definition
 */
final class LearningAssessment extends Model
{
    protected $fillable = ['organization_id', 'release_id', 'lesson_node_id', 'revision', 'state', 'title', 'kind', 'definition'];

    protected function casts(): array
    {
        return ['definition' => 'array'];
    }
}
