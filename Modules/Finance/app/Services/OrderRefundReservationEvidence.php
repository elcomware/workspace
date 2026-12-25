<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\Approvals;
use DateTimeImmutable;
use Modules\Finance\Models\OrderRefundReservation;
use Modules\Finance\Models\OrderRefundReservationDecision;

/** Protected append-only request and decision evidence; no proof of actual returned funds. */
final class OrderRefundReservationEvidence
{
    public function __construct(private readonly Approvals $approvals) {}

    public static function binding(OrderRefundReservation $r): string
    {
        return hash('sha256', json_encode(['manual-refund-reservation-v1', $r->organization_id, $r->request_id, $r->case_id, $r->order_id, $r->order_line_id, $r->invoice_id, $r->receipt_id, $r->account_id, $r->seller_id, $r->currency, $r->minor_units, $r->source_amount, $r->amount, $r->quoted_unreserved, $r->source_digest, $r->case_binding, $r->requester_id, $r->requester_user_id, $r->reviewer_id, $r->reviewer_user_id, $r->requested_at->toDateTimeString()], JSON_THROW_ON_ERROR));
    }

    /** Null is unavailable/inconsistent, never a released reservation. */
    public function state(OrderRefundReservation $r, ?OrderRefundReservationDecision $decision): ?string
    {
        if (! hash_equals($r->binding, self::binding($r)) || $r->requester_id === $r->reviewer_id || $r->requester_user_id === $r->reviewer_user_id
            || $r->requested_at->isFuture() || ! is_numeric($r->amount) || ! is_numeric($r->source_amount) || ! is_numeric($r->quoted_unreserved)
            || bccomp($r->amount, '0', 4) <= 0 || bccomp($r->amount, $r->quoted_unreserved, 4) > 0 || bccomp($r->quoted_unreserved, $r->source_amount, 4) > 0
            || $r->minor_units < 0 || $r->minor_units > 4 || bccomp($r->amount, bcadd($r->amount, '0', $r->minor_units), 4) !== 0) {
            return null;
        }
        $state = $this->approvals->configurationState($r->organization_id, $r->approval_id, $r->binding);
        if ($state === null || $state['requesterId'] !== $r->requester_id || $state['reviewerId'] !== $r->reviewer_id || $state['authorUserId'] !== $r->requester_user_id) {
            return null;
        }
        if ($decision === null) {
            return $state['status'] === 'pending' && $state['decidedAt'] === null ? 'pending' : null;
        }
        $approvedAt = $state['decidedAt'] === null ? false : DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $state['decidedAt']);
        if ($decision->organization_id !== $r->organization_id || $decision->reservation_id !== $r->id || $decision->reviewer_id !== $r->reviewer_id || $decision->reviewer_user_id !== $r->reviewer_user_id
            || ! in_array($decision->outcome, ['approved', 'declined'], true) || $state['status'] !== ($decision->outcome === 'approved' ? 'approved' : 'rejected')
            || $approvedAt === false || $approvedAt->getTimestamp() > $decision->decided_at->getTimestamp() || $decision->decided_at->isBefore($r->requested_at) || $decision->decided_at->isFuture()) {
            return null;
        }

        return $decision->outcome;
    }
}
