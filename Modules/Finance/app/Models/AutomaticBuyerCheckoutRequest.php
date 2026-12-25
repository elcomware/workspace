<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $order_id
 * @property int|null $buyer_user_id
 * @property int $generation
 * @property string $state
 * @property Carbon $queued_at
 */
final class AutomaticBuyerCheckoutRequest extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['generation' => 'integer', 'queued_at' => 'datetime'];
    }
}
