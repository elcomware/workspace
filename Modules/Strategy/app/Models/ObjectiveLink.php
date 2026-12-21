<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $plan_id
 * @property int $from_objective_id
 * @property int $to_objective_id
 * @property string|null $label
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'plan_id', 'from_objective_id', 'to_objective_id', 'label'])]
class ObjectiveLink extends Model
{
    protected $table = 'objective_links';
}
