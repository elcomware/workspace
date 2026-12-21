<?php

namespace Modules\People\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property bool $paid
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'name', 'paid'])]
class LeaveType extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['paid' => 'boolean'];
    }
}
