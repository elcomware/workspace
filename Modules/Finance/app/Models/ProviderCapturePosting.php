<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $observation_id
 * @property int $session_id
 * @property int $preflight_id
 * @property int $order_id
 * @property int $invoice_id
 * @property int $clearing_policy_id
 * @property int $clearing_approval_id
 * @property int $receivable_entry_id
 * @property int $receivable_line_id
 * @property int $clearing_account_id
 * @property int $receivable_account_id
 * @property string $capture_identity_digest
 * @property string $binding
 * @property string $currency
 * @property string $amount
 * @property Carbon $posting_date
 * @property Carbon $posted_at
 */
final class ProviderCapturePosting extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['capture_identity_digest', 'binding'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'posting_date' => 'date', 'posted_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Verified capture posting history is immutable.'));
        self::deleting(static fn () => throw new LogicException('Verified capture posting history is immutable.'));
    }
}
