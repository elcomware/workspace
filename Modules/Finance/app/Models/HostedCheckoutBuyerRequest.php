<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $reservation_id
 * @property int|null $buyer_user_id
 * @property int $generation
 * @property string $state
 * @property Carbon $requested_at
 * @property Carbon $queued_at
 * @property Carbon|null $released_at
 */
#[Fillable(['organization_id', 'reservation_id', 'buyer_user_id', 'generation', 'state', 'requested_at', 'queued_at', 'released_at'])]
final class HostedCheckoutBuyerRequest extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['generation' => 'integer', 'requested_at' => 'datetime', 'queued_at' => 'datetime', 'released_at' => 'datetime'];
    }
}
