<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Finance\Models\Concerns\BelongsToLegalEntity;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $legal_entity_id
 * @property int|null $parent_id
 * @property string $code
 * @property string $name
 * @property string $category
 * @property string $normal_side
 * @property bool $active
 * @property string|null $role
 * @property string|null $pack_code
 * @property int|null $class
 * @property bool $postable
 * @property string|null $section
 * @property string|null $display_name
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'legal_entity_id', 'parent_id', 'code', 'name', 'category', 'normal_side', 'active', 'role', 'pack_code', 'class', 'postable', 'section', 'display_name'])]
class LedgerAccount extends Model
{
    use BelongsToLegalEntity;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['active' => 'boolean', 'postable' => 'boolean', 'class' => 'integer'];
    }
}
