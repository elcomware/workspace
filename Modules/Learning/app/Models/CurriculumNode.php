<?php

namespace Modules\Learning\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $organization_id
 * @property int|null $parent_id
 * @property string $kind
 * @property string $source_locale
 * @property int $position
 */
final class CurriculumNode extends Model
{
    protected $table = 'learning_curriculum_nodes';

    protected $fillable = ['organization_id', 'parent_id', 'kind', 'source_locale', 'position'];
}
