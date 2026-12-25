<?php

namespace Modules\Sales\Services;

use App\Models\Organization;
use App\Support\TableQuery;
use Illuminate\Support\Facades\DB;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesOrderLine;

final class OrderRegister
{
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
        $orders = SalesOrder::query()->where('organization_id', $org)->with(['account', 'line'])->whereIn('id', $page['ids'])->get()->keyBy('id');
        $rows = [];
        foreach ($page['ids'] as $id) {
            $order = $orders->get((int) $id);
            if ($order !== null) {
                $rows[] = $this->row($order);
            }
        }
        $selected = $open === null ? ($orders->get((int) ($page['ids'][0] ?? 0))) : SalesOrder::query()
            ->where('organization_id', $org)->with(['account', 'line'])->findOrFail($open);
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
        ];
    }
}
