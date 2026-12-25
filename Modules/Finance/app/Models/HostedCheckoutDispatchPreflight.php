<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Immutable reviewed Finance preflight, never proof of capture, payout or entitlement.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $claim_id
 * @property int $receivable_entry_id
 * @property int $receivable_line_id
 * @property int $clearing_policy_id
 * @property int $clearing_policy_version
 * @property int $clearing_approval_id
 * @property string|null $digital_snapshot_digest
 * @property string|null $digital_window_digest
 * @property string|null $training_consent_digest
 * @property string|null $training_seat_digest
 * @property int|null $release_readiness_id
 * @property Carbon $checked_at
 */
#[Fillable(['organization_id', 'claim_id', 'receivable_entry_id', 'receivable_line_id', 'clearing_policy_id', 'clearing_policy_version', 'clearing_approval_id', 'digital_snapshot_digest', 'digital_window_digest', 'release_readiness_id', 'training_consent_digest', 'training_seat_digest', 'checked_at'])]
final class HostedCheckoutDispatchPreflight extends Model
{
    public $timestamps = false;

    protected $hidden = ['receivable_entry_id', 'receivable_line_id', 'clearing_policy_id', 'clearing_approval_id', 'digital_snapshot_digest', 'digital_window_digest', 'training_consent_digest', 'training_seat_digest'];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Checkout dispatch preflight history is immutable.'));
        self::deleting(static fn () => throw new LogicException('Checkout dispatch preflight history is immutable.'));
    }
}
