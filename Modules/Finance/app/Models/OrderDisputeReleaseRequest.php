<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $request_id
 * @property int $case_id
 * @property int $continued_decision_id
 * @property string $case_binding
 * @property string $observed_billing_state
 * @property string $observed_verified_received
 * @property string $observed_remaining
 * @property string $reason_code
 * @property int $requester_id
 * @property int $requester_user_id
 * @property int $reviewer_id
 * @property int $reviewer_user_id
 * @property int $approval_id
 * @property string $binding
 * @property Carbon $requested_at
 * @property Carbon $expires_at
 */
#[Fillable(['organization_id', 'request_id', 'case_id', 'continued_decision_id', 'case_binding', 'observed_billing_state', 'observed_verified_received', 'observed_remaining', 'reason_code', 'requester_id', 'requester_user_id', 'reviewer_id', 'reviewer_user_id', 'approval_id', 'binding', 'requested_at', 'expires_at'])]
#[Hidden(['case_binding', 'binding', 'requester_user_id', 'reviewer_user_id'])]
final class OrderDisputeReleaseRequest extends Model
{
    public $timestamps = false;

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['observed_verified_received' => 'decimal:4', 'observed_remaining' => 'decimal:4', 'requested_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Dispute release request history is immutable.'));
        self::deleting(static fn () => throw new LogicException('Dispute release request history is immutable.'));
    }
}
