<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\Approvals;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use Modules\Finance\Models\AutomaticCheckoutExecution;
use Modules\Finance\Models\AutomaticCheckoutPolicy;

/** Historical independent approval and exact execution binding. Buyer revocation/deletion cannot erase actual accounting. */
final class AutomaticCheckoutExecutionEvidence
{
    public function __construct(private readonly Approvals $approvals) {}

    public static function binding(AutomaticCheckoutExecution $execution, AcceptedOrderSnapshot $order): string
    {
        $facts = [$execution->organization_id, $execution->policy_id, $execution->policy_binding,
            $execution->order_id, $execution->order_line_id, $execution->seller_id, $execution->account_id, $execution->snapshot_digest,
            $order->reference, $order->purchasePolicyId, $order->publicationHash, $order->offerId, $order->origin, $order->fulfilment, $order->currency,
            $order->minorUnits, $order->net, $order->taxRate, $order->tax, $order->total, $order->taxPolicy, $order->acceptedAt,
            $execution->issue_date->toDateString(), $execution->due_date->toDateString(), $execution->locale, $execution->prepared_at->copy()->utc()->format('Y-m-d\TH:i:sP')];

        // Preserve the exact historical digital binding. Training has its own version and seat witness.
        return hash('sha256', json_encode($order->origin === 'training' ? ['automatic_training_checkout_execution_v1', ...$facts, $execution->training_seat_digest] : ['automatic_checkout_execution_v1', ...$facts], JSON_THROW_ON_ERROR));
    }

    public function find(AcceptedOrderSnapshot $order, int $id): ?AutomaticCheckoutExecution
    {
        $execution = AutomaticCheckoutExecution::query()->where('organization_id', $order->organizationId)->whereKey($id)->first();
        if ($execution === null || ! OrderIncomeScope::supportsAutomatic($order) || $execution->purpose !== $order->origin
            || ($order->origin === 'digital' && $execution->training_seat_digest !== null)
            || ($order->origin === 'training' && ($execution->training_seat_digest === null || preg_match('/\A[a-f0-9]{64}\z/', $execution->training_seat_digest) !== 1))
            || $execution->order_id !== $order->orderId || $execution->order_line_id !== $order->lineId
            || $execution->seller_id !== $order->sellerId || $execution->account_id !== $order->accountId
            || ! hash_equals($execution->binding, self::binding($execution, $order))) {
            return null;
        }
        $policy = AutomaticCheckoutPolicy::query()->where('organization_id', $order->organizationId)->where('legal_entity_id', $order->sellerId)->whereKey($execution->policy_id)->first();
        if ($policy === null || $policy->binding === null || $policy->approval_id === null || $policy->decided_at === null || $policy->decided_at->gt($execution->prepared_at)
            || ! in_array($policy->status, ['approved', 'revoked'], true) || ($policy->revoked_at !== null && $policy->revoked_at->lt($execution->prepared_at))
            || ! hash_equals($policy->binding, $execution->policy_binding) || ! hash_equals($policy->scope_key, OrderIncomeScope::key($order))
            || $policy->currency !== $order->currency || $policy->locale !== $execution->locale
            || $execution->issue_date->lt($policy->effective_from) || $execution->issue_date->gt($policy->effective_to)
            || $execution->due_date->toDateString() !== $execution->issue_date->copy()->addDays($policy->due_days)->toDateString()) {
            return null;
        }
        $approval = $this->approvals->configurationState($order->organizationId, $policy->approval_id, $policy->binding);
        if ($approval === null || $approval['status'] !== 'approved' || $approval['decidedAt'] === null
            || $approval['requesterId'] !== $policy->author_id || $approval['reviewerId'] !== $policy->reviewer_id) {
            return null;
        }

        return $execution;
    }
}
