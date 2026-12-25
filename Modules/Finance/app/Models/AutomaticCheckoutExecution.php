<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Immutable commercial system execution; actual actor is the system, named policy review separate.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $policy_id
 * @property int $order_id
 * @property int $order_line_id
 * @property int $seller_id
 * @property int $account_id
 * @property int|null $buyer_user_id
 * @property string $policy_binding
 * @property string $purpose
 * @property string|null $training_seat_digest
 * @property string $snapshot_digest
 * @property string $binding
 * @property Carbon $issue_date
 * @property Carbon $due_date
 * @property string $locale
 * @property Carbon $prepared_at
 */
final class AutomaticCheckoutExecution extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['policy_binding', 'snapshot_digest', 'training_seat_digest', 'binding', 'buyer_user_id'];

    protected function casts(): array
    {
        return ['issue_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d', 'prepared_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Automatic checkout execution is immutable.'));
        self::deleting(fn () => throw new \LogicException('Automatic checkout execution must be retained.'));
    }
}
