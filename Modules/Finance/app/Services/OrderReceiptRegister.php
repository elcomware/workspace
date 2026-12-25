<?php

namespace Modules\Finance\Services;

use App\Contracts\Finance\OrderBilling;
use App\Contracts\Sales\AcceptedOrderChoices;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\TableQuery;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\OrderInvoiceBinding;
use Modules\Finance\Models\OrderReceiptReview;

final class OrderReceiptRegister
{
    public function __construct(private readonly AcceptedOrderChoices $choices, private readonly AcceptedOrders $orders, private readonly OrderBilling $billing) {}

    /** @return array<string,mixed> */
    public function page(Organization $org, Membership $actor, bool $canReview, ?int $open): array
    {
        $index = DB::table('order_receipt_reviews as r')->join('invoices as i', fn ($j) => $j->on('i.id', 'r.invoice_id')->on('i.organization_id', 'r.organization_id'))
            ->where('r.organization_id', $org->id)->selectRaw('r.id as id, i.reference as invoice, r.status as status, r.currency as currency, cast(r.requested_at as text) as requested');
        $page = TableQuery::page($index, ['invoice', 'status', 'currency', 'requested'], ['status', 'currency'], 'requested desc, id desc', [], $open === null ? null : (string) $open);
        $ids = array_map('intval', $page['ids']);
        if ($open !== null && ! in_array($open, $ids, true)) {
            $ids[] = $open;
        }
        // Never select encrypted evidence or source/binding secrets for the register.
        $records = DB::table('order_receipt_reviews as r')
            ->join('invoices as i', fn ($j) => $j->on('i.id', 'r.invoice_id')->on('i.organization_id', 'r.organization_id'))
            ->join('bank_accounts as b', fn ($j) => $j->on('b.id', 'r.bank_id')->on('b.organization_id', 'r.organization_id'))
            ->join('memberships as rq', fn ($j) => $j->on('rq.id', 'r.requester_id')->on('rq.organization_id', 'r.organization_id'))
            ->join('memberships as rv', fn ($j) => $j->on('rv.id', 'r.reviewer_id')->on('rv.organization_id', 'r.organization_id'))
            ->join('users as qu', 'qu.id', 'rq.user_id')->join('users as vu', 'vu.id', 'rv.user_id')
            ->where('r.organization_id', $org->id)->whereIn('r.id', $ids)
            ->get(['r.id', 'r.order_id', 'r.invoice_id', 'i.reference as invoice', 'r.amount', 'r.currency', 'r.status', 'r.requested_at', 'r.decided_at', 'r.reviewer_id', 'qu.name as requester', 'vu.name as reviewer', 'b.name as bank'])
            ->keyBy('id');
        $orderLabels = $this->choices->byIds($org->id, array_values($records->pluck('order_id')->map(fn ($id): int => (int) $id)->unique()->all()));
        $rows = [];
        foreach ($ids as $id) {
            $r = $records->get($id);
            if ($r === null) {
                continue;
            }
            $order = $orderLabels[(int) $r->order_id] ?? null;
            $rows[$id] = [
                'id' => (int) $r->id, 'orderId' => (int) $r->order_id, 'order' => $order?->reference, 'account' => $order?->accountName,
                'invoice' => $r->invoice, 'amount' => (string) $r->amount, 'currency' => $r->currency, 'minorUnits' => $order?->minorUnits,
                'status' => $r->status, 'requested' => $r->requested_at, 'decided' => $r->decided_at,
                'requester' => $r->requester, 'reviewer' => $r->reviewer, 'bank' => $r->bank,
                'canReview' => $canReview && (int) $r->reviewer_id === $actor->id && $r->status === 'pending',
            ];
        }
        $selected = $open === null ? ($rows[$ids[0] ?? 0] ?? null) : ($rows[$open] ?? null);
        abort_if($open !== null && $selected === null, 404);
        $counts = OrderReceiptReview::query()->where('organization_id', $org->id)->selectRaw('status, count(*) as matches')->groupBy('status')->pluck('matches', 'status')->all();

        return ['table' => ['rows' => array_values(array_intersect_key($rows, array_fill_keys(array_map('intval', $page['ids']), true))), 'serverState' => $page['state']],
            'selected' => $selected, 'counts' => array_map('intval', $counts)];
    }

    /** @return list<array<string,mixed>> */
    public function orderChoices(Organization $org, string $search): array
    {
        $choices = $this->choices->options($org->id, $search);
        $bindings = OrderInvoiceBinding::query()->where('organization_id', $org->id)->whereIn('order_id', array_map(fn ($x) => $x->id, $choices))->pluck('invoice_id', 'order_id');

        return array_map(fn ($order) => [...get_object_vars($order), 'linked' => $bindings->has($order->id)], $choices);
    }

    /**
     * Existing issued candidates, not approval; LinkAcceptedOrderInvoice re-verifies full evidence.
     *
     * @return array<string,mixed>
     */
    public function options(Organization $org, int $orderId): array
    {
        $order = $this->orders->find($org->id, $orderId);
        abort_if($order === null, 404);
        $bound = OrderInvoiceBinding::query()->where('organization_id', $org->id)->where('order_id', $orderId)->first();
        if ($bound !== null) {
            $invoice = Invoice::query()->where('organization_id', $org->id)->findOrFail($bound->invoice_id);
            $billing = $this->billing->find($org->id, $orderId);

            return ['linked' => true, 'invoice' => $invoice->reference, 'billing' => $billing, 'candidates' => []];
        }
        $rows = DB::table('invoices as i')->join('issued_invoice_tax_snapshots as s', fn ($j) => $j->on('s.invoice_id', 'i.id')->on('s.organization_id', 'i.organization_id'))
            ->where('i.organization_id', $org->id)->where('i.legal_entity_id', $order->sellerId)->where('i.account_id', $order->accountId)->where('i.currency', $order->currency)
            ->where('i.status', 'issued')->where('i.issued_on', '>=', $order->buyerAcceptedOn)
            ->where('s.legal_entity_id', $order->sellerId)->where('s.currency', $order->currency)->where('s.net', $order->net)->where('s.tax', $order->tax)->where('s.gross', $order->total)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('allocations as a')->whereColumn('a.organization_id', 'i.organization_id')->whereColumn('a.invoice_id', 'i.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('order_invoice_bindings as b')->whereColumn('b.organization_id', 'i.organization_id')->whereColumn('b.invoice_id', 'i.id'))
            ->orderByDesc('i.issued_on')->orderByDesc('i.id')->limit(25)->get(['i.id', 'i.reference', 'i.issued_on', 's.gross']);

        return ['linked' => false, 'invoice' => null, 'billing' => null, 'candidates' => $rows->map(fn ($r) => ['id' => (int) $r->id, 'reference' => $r->reference, 'issuedOn' => $r->issued_on, 'total' => (string) $r->gross])->all()];
    }

    /**
     * Exact-reference search, not a payer match. No statement reference or raw evidence returned.
     *
     * @return list<array<string,mixed>>
     */
    public function sources(Organization $org, int $orderId, string $reference): array
    {
        $billing = $this->billing->find($org->id, $orderId);
        if ($billing === null || $billing->state !== 'collectible') {
            return [];
        }

        return array_values(DB::table('bank_transactions as t')->join('bank_accounts as b', fn ($j) => $j->on('b.id', 't.bank_id')->on('b.organization_id', 't.organization_id'))
            ->join('bank_transaction_matches as m', fn ($j) => $j->on('m.bank_transaction_id', 't.id')->on('m.organization_id', 't.organization_id'))
            ->join('journal_entries as e', fn ($j) => $j->on('e.id', 't.entry_id')->on('e.organization_id', 't.organization_id'))
            ->where('t.organization_id', $org->id)->where('b.legal_entity_id', $billing->sellerId)->where('b.currency', $billing->currency)
            ->where('e.legal_entity_id', $billing->sellerId)->where('e.status', 'posted')->whereNull('e.reversal_of_id')
            ->whereRaw('lower(trim(t.reference)) = lower(?)', [trim($reference)])->where('t.amount', '>', 0)->where('t.amount', '<=', $billing->remaining)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('order_receipt_reviews as r')->whereColumn('r.organization_id', 't.organization_id')->whereColumn('r.bank_transaction_id', 't.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('verified_receipts as v')->whereColumn('v.organization_id', 't.organization_id')->whereColumn('v.bank_transaction_id', 't.id'))
            ->orderByDesc('t.booked_on')->orderBy('t.id')->limit(25)->get(['t.id', 't.bank_id', 't.booked_on', 't.amount', 'b.name'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'bankId' => (int) $r->bank_id, 'date' => $r->booked_on, 'amount' => (string) $r->amount, 'bank' => $r->name])->all());
    }
}
