<?php

namespace Modules\Jurisdictions\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $pack_code
 * @property string $code
 * @property string $name_fr
 * @property string|null $name_en
 * @property int $class
 * @property string $category
 * @property string $normal_side
 * @property string|null $parent_code
 * @property bool $postable
 * @property string|null $role
 * @property string|null $section
 * @property string|null $effective_from
 * @property string|null $effective_to
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['pack_code', 'code', 'name_fr', 'name_en', 'class', 'category', 'normal_side', 'parent_code', 'postable', 'role', 'section', 'effective_from', 'effective_to'])]
class JurisdictionPackAccount extends Model
{
    protected function casts(): array
    {
        return [
            'class' => 'integer',
            'postable' => 'boolean',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }
}
