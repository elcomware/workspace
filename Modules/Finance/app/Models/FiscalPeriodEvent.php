<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One closing or reopening of a fiscal period, with the person and the reason.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $legal_entity_id
 * @property int $period_id
 * @property string $action
 * @property int|null $actor_id
 * @property string|null $reason
 * @property Carbon $created_at
 */
#[Fillable(['organization_id', 'legal_entity_id', 'period_id', 'action', 'actor_id', 'reason'])]
class FiscalPeriodEvent extends Model
{
    public const UPDATED_AT = null;
}
