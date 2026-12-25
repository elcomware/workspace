<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Durable operational recheck cooldown; not settlement evidence.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $reservation_id
 * @property int $session_id
 * @property int $attempts
 * @property Carbon $last_checked_at
 * @property Carbon|null $next_check_at
 * @property string $last_status
 */
#[Fillable(['organization_id', 'reservation_id', 'session_id', 'attempts', 'last_checked_at', 'next_check_at', 'last_status'])]
final class HostedCheckoutRecheck extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['attempts' => 'integer', 'last_checked_at' => 'datetime', 'next_check_at' => 'datetime'];
    }
}
