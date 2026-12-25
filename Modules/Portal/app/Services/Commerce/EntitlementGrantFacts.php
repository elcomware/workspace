<?php

namespace Modules\Portal\Services\Commerce;

use App\Contracts\Commerce\DigitalEntitlementGrant;
use Modules\Portal\Models\CommerceEntitlementGrant;

final class EntitlementGrantFacts
{
    /** @return array<string,mixed> */
    public static function fields(EntitlementIssueFacts $facts): array
    {
        $accepted = $facts->accepted;
        $order = $accepted->order;
        $settlement = $facts->settlement;
        $policy = $facts->policy;

        return [
            'organization_id' => $order->organizationId, 'order_id' => $order->orderId, 'line_id' => $order->lineId,
            'buyer_user_id' => $accepted->buyerUserId, 'intent_id' => $accepted->intentId, 'generation' => 1,
            'purchase_policy_id' => $order->purchasePolicyId, 'snapshot_digest' => $accepted->snapshotDigest,
            'fulfilment' => $facts->fulfilment, 'delivery' => $facts->delivery(),
            'invoice_id' => $settlement->invoiceId, 'seller_id' => $order->sellerId, 'account_id' => $order->accountId,
            'currency' => $order->currency, 'minor_units' => $order->minorUnits, 'total' => $order->total,
            'evidence_digest' => $settlement->evidenceDigest, 'evidence_revision' => $settlement->revision,
            'verified_full_at' => $facts->window->startsAt, 'window_policy_version' => $policy->policyVersion,
            'window_policy_digest' => $policy->policyDigest, 'start_basis' => $policy->startBasis,
            'starts_at' => $facts->window->startsAt, 'expires_at' => $facts->window->expiresAt,
        ];
    }

    public static function matches(CommerceEntitlementGrant $grant, EntitlementIssueFacts $facts): bool
    {
        $expected = self::fields($facts);
        foreach ($expected as $field => $value) {
            $stored = $grant->getAttribute($field);
            if ($value instanceof \DateTimeInterface) {
                if (! $stored instanceof \DateTimeInterface || $stored->format('U.u') !== $value->format('U.u')) {
                    return false;
                }
            } elseif (is_array($value)) {
                if (! is_array($stored) || self::canonical($stored) !== self::canonical($value)) {
                    return false;
                }
            } elseif ($stored !== $value) {
                return false;
            }
        }

        return true;
    }

    public static function describe(CommerceEntitlementGrant $grant): ?DigitalEntitlementGrant
    {
        return $grant->buyer_user_id === null ? null : new DigitalEntitlementGrant(
            $grant->id, $grant->organization_id, $grant->order_id, $grant->line_id, $grant->buyer_user_id, $grant->generation,
            $grant->fulfilment, $grant->starts_at->toISOString(), $grant->expires_at?->toISOString(),
        );
    }

    /** JSONB may reorder object keys, never array positions or value types. */
    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::canonical(...), $value);
    }
}
