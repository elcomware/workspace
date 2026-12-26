<?php

namespace Modules\Sales\Services;

use App\Contracts\Catalogue\PurchasableOffers;
use App\Models\Organization;
use App\Support\PublicFixedRequest;
use Illuminate\Support\Facades\DB;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesOrderLine;

/** Exact historical review comparison and selected-record-only traceability. */
final class FixedRequestOrderSource
{
    public function __construct(private readonly PurchasableOffers $offers) {}

    /** @return array<string, mixed>|null */
    public static function decode(mixed $json): ?array
    {
        if (! is_string($json)) {
            return null;
        }
        $snapshot = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return is_array($snapshot) ? $snapshot : null;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array{policy_id:int,offer_code:string,currency:string}|null
     */
    public static function reference(array $snapshot, int $organizationId): ?array
    {
        if (($snapshot['organization_id'] ?? null) !== $organizationId
            || ($snapshot['mode'] ?? null) !== 'fixed_request'
            || ($snapshot['fulfilment'] ?? null) !== 'service'
            || ! is_int($snapshot['policy_id'] ?? null) || $snapshot['policy_id'] < 1
            || ! is_string($snapshot['offer_code'] ?? null)
            || ! is_string($snapshot['currency'] ?? null)) {
            return null;
        }

        return ['policy_id' => $snapshot['policy_id'], 'offer_code' => $snapshot['offer_code'], 'currency' => $snapshot['currency']];
    }

    /**
     * @param  array<string, mixed>  $frozen
     * @param  array<string, mixed>  $actual
     */
    private static function same(array $frozen, array $actual): bool
    {
        ksort($frozen);
        ksort($actual);

        return $frozen === $actual;
    }

    /** @param array<string, mixed> $frozen */
    public static function matchesOrder(array $frozen, SalesOrder $order, SalesOrderLine $line): bool
    {
        return self::same($frozen, [
            'policy_id' => $line->purchase_policy_id, 'organization_id' => $order->organization_id,
            'offer_id' => $line->offer_id, 'offer_code' => $line->offer_code,
            'mode' => 'fixed_request', 'fulfilment' => $line->fulfilment,
            'seller_id' => $order->seller_id, 'currency' => $order->currency, 'minor_units' => $order->minor_units,
            'net' => $line->net, 'tax_rate' => $line->tax_rate, 'tax' => $line->tax, 'total' => $line->total,
            'tax_policy' => $line->tax_policy, 'title_en' => $line->title_en, 'title_fr' => $line->title_fr,
            'terms_version' => $line->terms_version, 'terms_en' => $line->terms_en, 'terms_fr' => $line->terms_fr,
            'scope_en' => $line->scope_en, 'scope_fr' => $line->scope_fr,
            'publication_hash' => $line->publication_hash, 'effective_from' => $line->effective_from->toDateString(),
            'effective_to' => $line->effective_to?->toDateString(),
        ]) && $order->net === $line->net && $order->tax === $line->tax && $order->total === $line->total;
    }

    /**
     * @return array{snapshot:array<string,mixed>,order:array{state:string,order_id:int|null,reference:string|null}|null}|null
     */
    public function selected(Organization $organization, int $enquiryId, bool $canViewOrder, bool $canRequestOrder, string $stage): ?array
    {
        $row = DB::table('enquiry_fixed_requests as f')
            ->leftJoin('sales_order_enquiry_sources as s', fn ($join) => $join->on('s.organization_id', 'f.organization_id')->on('s.enquiry_id', 'f.enquiry_id'))
            ->leftJoin('sales_orders as o', fn ($join) => $join->on('o.organization_id', 's.organization_id')->on('o.id', 's.sales_order_id'))
            ->where('f.organization_id', $organization->id)->where('f.enquiry_id', $enquiryId)
            ->first(['f.snapshot', 'o.id as order_id', 'o.reference']);
        $snapshot = self::decode($row?->snapshot);
        if ($row === null || $snapshot === null) {
            return null;
        }
        $order = null;
        if ($canViewOrder) {
            if ($row->order_id !== null) {
                $order = ['state' => 'linked', 'order_id' => (int) $row->order_id, 'reference' => (string) $row->reference];
            } elseif ($canRequestOrder) {
                $state = 'stale';
                if (! in_array($stage, ['New', 'Discovery', 'Proposal'], true)) {
                    $state = 'closed';
                } elseif (($reference = self::reference($snapshot, $organization->id)) !== null) {
                    $policy = $this->offers->find($organization->id, $reference['offer_code'], $reference['currency'], now()->toDateString());
                    if ($policy !== null && PublicFixedRequest::eligible($policy) && self::same($snapshot, PublicFixedRequest::snapshot($policy))) {
                        $state = 'ready';
                    }
                }
                $order = ['state' => $state, 'order_id' => null, 'reference' => null];
            }
        }

        return ['snapshot' => array_intersect_key($snapshot, array_flip([
            'offer_code', 'title_en', 'title_fr', 'scope_en', 'scope_fr', 'terms_en', 'terms_fr',
            'terms_version', 'currency', 'minor_units', 'net', 'tax', 'total',
        ])), 'order' => $order];
    }

    /** Linked order account is the explicit historical CRM association, not a guest identity. */
    public static function linkedAccount(int $organizationId, int $enquiryId): ?int
    {
        $id = DB::table('sales_order_enquiry_sources as s')
            ->join('sales_orders as o', fn ($join) => $join->on('o.organization_id', 's.organization_id')->on('o.id', 's.sales_order_id'))
            ->where('s.organization_id', $organizationId)->where('s.enquiry_id', $enquiryId)->value('o.account_id');

        return $id === null ? null : (int) $id;
    }

    /** @return array{lead_key:string,enquiry_id:int}|null */
    public static function backlink(SalesOrder $order): ?array
    {
        $row = DB::table('sales_order_enquiry_sources as s')
            ->leftJoin('opportunities as o', fn ($join) => $join->on('o.organization_id', 's.organization_id')->on('o.enquiry_id', 's.enquiry_id'))
            ->where('s.organization_id', $order->organization_id)->where('s.sales_order_id', $order->id)
            ->first(['s.enquiry_id', 'o.id as opportunity_id']);

        return $row === null ? null : [
            'enquiry_id' => (int) $row->enquiry_id,
            'lead_key' => $row->opportunity_id === null ? 'e'.$row->enquiry_id : 'o'.$row->opportunity_id,
        ];
    }
}
