<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $plan_id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property int $position
 * @property string $color_token
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'plan_id', 'code', 'name', 'description', 'position', 'color_token'])]
class StrategyPerspective extends Model
{
    protected $table = 'strategy_perspectives';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['position' => 'integer'];
    }
}
