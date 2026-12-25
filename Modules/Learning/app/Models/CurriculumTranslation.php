<?php

namespace Modules\Learning\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $node_id
 * @property string $locale
 * @property string $title
 * @property string $notes
 * @property array<string,mixed>|null $content
 * @property int $revision
 * @property int $source_revision
 * @property string $state
 */
final class CurriculumTranslation extends Model
{
    protected $table = 'learning_curriculum_translations';

    protected function casts(): array
    {
        return ['content' => 'array'];
    }

    protected $fillable = ['organization_id', 'node_id', 'locale', 'title', 'notes', 'content', 'revision', 'source_revision', 'state'];
}
