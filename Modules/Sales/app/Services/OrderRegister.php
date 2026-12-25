<?php

namespace Modules\Sales\Services;

use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderBilling;
use App\Models\Organization;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesOrderLine;

final class OrderRegister
{
    public function __construct(private readonly OrderBilling $billing, private readonly OrderAccessHolds $holds) {}

    /** @return array<string,mixed> */
    public function forOrganization(Organization $organization, ?int $open): array
    {
        $org = $organization->id;
        $index = DB::table('sales_orders as o')
            ->join('accounts as a', fn ($join) => $join->on('a.id', 'o.account_id')->on('a.organization_id', 'o.organization_id'))
            ->join('sales_order_lines as l', fn ($join) => $join->on('l.sales_order_id', 'o.id')->on('l.organization_id', 'o.organization_id'))
            ->where('o.organization_id', $org)
            ->selectRaw('o.id as id, o.reference as reference, a.name as account_name, l.title_en as offer_name, l.title_fr as offer_fr, o.status as status, o.origin as origin, o.currency as currency, o.created_at as created');
        $page = TableQuery::page($index, ['reference', 'account_name', 'offer_name', 'status', 'origin', 'currency', 'created'], ['status', 'origin', 'currency'], 'created desc, id desc', ['offer_fr'], batchFacets: true);
        $ids = $page['ids'];
        if ($open !== null) {
            $ids[] = $open;
        }
        $orders = SalesOrder::query()->where('organization_id', $org)->with(['account', 'line'])->whereIn('id', array_unique($ids))->get()->keyBy('id');
        $rows = [];
        foreach ($page['ids'] as $id) {
            $order = $orders->get((int) $id);
            if ($order !== null) {
                $rows[] = $this->row($order);
            }
        }
        $selected = $orders->get($open ?? (int) ($page['ids'][0] ?? 0));
        if ($open !== null && $selected === null) {
            throw (new ModelNotFoundException)->setModel(SalesOrder::class, [$open]);
        }
        $counts = SalesOrder::query()->where('organization_id', $org)->selectRaw('status, count(*) as matches')->groupBy('status')->pluck('matches', 'status')->all();

        return [
            'table' => ['rows' => $rows, 'serverState' => $page['state']],
            'selected' => $selected === null ? null : $this->detail($selected),
            'counts' => array_map(static fn ($value): int => (int) $value, $counts),
        ];
    }

    /** @return array<string,mixed> */
    private function row(SalesOrder $order): array
    {
        $line = $order->line;

        return [
            'id' => $order->id, 'reference' => $order->reference, 'account_name' => $order->account->name ?? '',
            'offer_name' => $line->title_en ?? '', 'offer_fr' => $line->title_fr ?? '',
            'status' => $order->status, 'origin' => $order->origin, 'currency' => $order->currency, 'minor_units' => $order->minor_units,
            'total' => $order->total, 'created' => $order->created_at->toIso8601String(),
        ];
    }

    /** @return array<string,mixed> */
    private function detail(SalesOrder $order): array
    {
        $line = $order->line;
        abort_unless($line instanceof SalesOrderLine, 404);

        return [
            ...$this->row($order), 'revision' => $order->revision,
            'net' => $line->net, 'tax' => $line->tax, 'tax_rate' => $line->tax_rate, 'tax_policy' => $line->tax_policy,
            'terms_version' => $line->terms_version, 'terms_en' => $line->terms_en, 'terms_fr' => $line->terms_fr,
            'scope_en' => $line->scope_en, 'scope_fr' => $line->scope_fr,
            'source_request' => FixedRequestOrderSource::backlink($order),
            'confirmed_at' => $order->confirmed_at?->toIso8601String(), 'accepted_at' => $order->accepted_at?->toIso8601String(),
            'buyer_accepted_on' => $order->buyer_accepted_on?->toDateString(), 'acceptance_reference' => $order->origin === 'fixed_request' ? $order->acceptance_reference : null,
            'cancelled_at' => $order->cancelled_at?->toIso8601String(), 'cancellation_reason' => $order->cancellation_reason,
            'collection' => $order->status === 'accepted' ? $this->collection($order, $line) : null,
        ];
    }

    /** Only selected accepted commercial records request these redacted, independent live authority facts.
     *
     * @return array{billing:array{state:string,verifiedReceived:string,remaining:string}|null,holds:array{activeCount:int,revision:int}|null}
     */
    private function collection(SalesOrder $order, SalesOrderLine $line): array
    {
        $billing = $this->billing->find($order->organization_id, $order->id);
        $holds = $this->holds->active($order->organization_id, $order->id);
        $projection = null;
        if ($billing !== null && $billing->organizationId === $order->organization_id && $billing->orderId === $order->id
            && $billing->accountId === $order->account_id && $billing->sellerId === $order->seller_id && $billing->invoiceId > 0
            && $billing->currency === $order->currency && $billing->minorUnits === $order->minor_units && $billing->total === $order->total
            && in_array($billing->state, ['collectible', 'settled'], true)
            && is_numeric($billing->verifiedReceived) && is_numeric($billing->remaining)
            && self::amount($billing->verifiedReceived) && self::amount($billing->remaining)
            && bcadd($billing->verifiedReceived, $billing->remaining, 4) === $order->total
            && ($billing->state === 'settled') === (bccomp($billing->remaining, '0', 4) === 0)) {
            $projection = ['state' => $billing->state, 'verifiedReceived' => $billing->verifiedReceived, 'remaining' => $billing->remaining];
        }

        return ['billing' => $projection, 'holds' => $holds !== null && $holds->organizationId === $order->organization_id && $holds->orderId === $order->id
            && $holds->lineId === $line->id && $holds->activeCount >= 0 && $holds->revision >= $holds->activeCount
            ? ['activeCount' => $holds->activeCount, 'revision' => $holds->revision] : null];
    }

    private static function amount(string $value): bool
    {
        return preg_match('/\A[0-9]{1,16}\.[0-9]{4}\z/', $value) === 1;
    }
}
