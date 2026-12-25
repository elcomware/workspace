<?php

namespace Modules\Finance\Services;

use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Sales\AcceptedOrderChoices;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\TableQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class OrderDisputeRegister
{
    public function __construct(private readonly AcceptedOrderChoices $choices, private readonly AcceptedOrders $orders, private readonly OrderBilling $billing, private readonly OrderAccessHolds $holds, private readonly OrderDisputeReleaseRegister $releases, private readonly OrderRefundReviewRegister $refunds) {}

    private function index(int $organizationId): Builder
    {
        return DB::table('order_dispute_cases as c')
            ->join('invoices as i', fn ($j) => $j->on('i.organization_id', 'c.organization_id')->on('i.id', 'c.invoice_id'))
            ->leftJoin('order_dispute_holds as h', fn ($j) => $j->on('h.organization_id', 'c.organization_id')->on('h.case_id', 'c.id'))
            ->leftJoin('order_dispute_decisions as d', fn ($j) => $j->on('d.organization_id', 'c.organization_id')->on('d.case_id', 'c.id'))
            ->leftJoin('order_dispute_release_decisions as r', fn ($j) => $j->on('r.organization_id', 'c.organization_id')->on('r.case_id', 'c.id')->where('r.outcome', 'approved'))
            ->where('c.organization_id', $organizationId);
    }

    private const STATE_SQL = "CASE WHEN h.id IS NULL THEN 'unavailable' WHEN d.id IS NULL THEN 'pending' WHEN d.outcome = 'continue_hold' AND r.id IS NOT NULL THEN 'released' WHEN d.outcome = 'continue_hold' THEN 'continued' WHEN d.outcome = 'dismiss' THEN 'dismissed' ELSE 'unavailable' END";

    /** @return array<string,mixed> */
    public function page(Organization $org, Membership $actor, bool $canReview, ?int $open): array
    {
        $index = $this->index($org->id)->selectRaw('c.id as id, i.reference as invoice, c.currency as currency, cast(c.requested_at as text) as requested, '.self::STATE_SQL.' as status');
        $page = TableQuery::page($index, ['invoice', 'status', 'currency', 'requested'], ['status', 'currency'], 'requested desc, id desc', [], $open === null ? null : (string) $open);
        $ids = array_map('intval', $page['ids']);
        if ($open !== null && ! in_array($open, $ids, true)) {
            $ids[] = $open;
        }
        // Broad metadata only: no reason code, binding, request UUID or user IDs.
        $rows = $this->index($org->id)
            ->join('memberships as rq', fn ($j) => $j->on('rq.organization_id', 'c.organization_id')->on('rq.id', 'c.requester_id'))
            ->join('memberships as rv', fn ($j) => $j->on('rv.organization_id', 'c.organization_id')->on('rv.id', 'c.reviewer_id'))
            ->join('users as qu', 'qu.id', 'rq.user_id')->join('users as vu', 'vu.id', 'rv.user_id')
            ->whereIn('c.id', $ids)
            ->select(['c.id', 'c.order_id', 'i.reference as invoice', 'c.order_total', 'c.currency', 'c.minor_units', 'c.requested_at', 'd.decided_at',
                'c.observed_billing_state', 'c.observed_verified_received', 'qu.name as requester', 'vu.name as reviewer', 'c.reviewer_id'])
            ->selectRaw(self::STATE_SQL.' as status')->get()->keyBy('id');
        $labels = $this->choices->byIds($org->id, array_values($rows->pluck('order_id')->map(fn ($id): int => (int) $id)->unique()->all()));
        $records = [];
        foreach ($ids as $id) {
            $row = $rows->get($id);
            if ($row === null) {
                continue;
            }
            $label = $labels[(int) $row->order_id] ?? null;
            $records[$id] = ['id' => $id, 'orderId' => (int) $row->order_id, 'order' => $label?->reference, 'account' => $label?->accountName,
                'invoice' => $row->invoice, 'total' => (string) $row->order_total, 'currency' => $row->currency, 'minorUnits' => (int) $row->minor_units,
                'status' => $row->status, 'requested' => $row->requested_at, 'decided' => $row->decided_at,
                'observedState' => $row->observed_billing_state, 'observedReceived' => $row->observed_verified_received === null ? null : (string) $row->observed_verified_received,
                'requester' => $row->requester, 'reviewer' => $row->reviewer,
                'canReview' => $canReview && (int) $row->reviewer_id === $actor->id && $row->status === 'pending'];
        }
        $selected = $open === null ? ($records[$ids[0] ?? 0] ?? null) : ($records[$open] ?? null);
        abort_if($open !== null && $selected === null, 404);
        if ($selected !== null) {
            $selected['activeHolds'] = $this->holds->active($org->id, $selected['orderId'])?->activeCount;
            $billing = $this->billing->find($org->id, $selected['orderId']);
            $selected['currentState'] = $billing?->state;
            $selected['currentReceived'] = $billing?->verifiedReceived;
            $selected['refund'] = in_array($selected['status'], ['continued', 'released'], true) ? $this->refunds->selected($org, $actor, $selected['id'], $selected['orderId'], $selected['status'], $canReview) : null;
            $selected['release'] = in_array($selected['status'], ['continued', 'released'], true) ? $this->releases->selected($org, $actor, $selected['id'], $selected['status'], $canReview) : null;
        }
        $counts = DB::query()->fromSub($index, 'case_register')->selectRaw('status, count(*) as matches')->groupBy('status')->pluck('matches', 'status')->all();

        return ['table' => ['rows' => array_values(array_intersect_key($records, array_fill_keys(array_map('intval', $page['ids']), true))), 'serverState' => $page['state']],
            'selected' => $selected, 'counts' => array_map('intval', $counts)];
    }

    /** Actual linked invoice choices. Search by invoice reference or bounded Sales order/client label.
     * @return list<array<string,mixed>>
     */
    public function choices(Organization $org, string $search): array
    {
        $query = DB::table('order_invoice_bindings as b')->join('invoices as i', fn ($j) => $j->on('i.organization_id', 'b.organization_id')->on('i.id', 'b.invoice_id'))
            ->where('b.organization_id', $org->id);
        $search = trim($search);
        if ($search !== '') {
            $needle = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $orderIds = array_map(fn ($choice) => $choice->id, $this->choices->options($org->id, $search));
            $query->where(fn ($q) => $q->whereRaw("lower(i.reference) like ? escape '!'", [$needle])->orWhereIn('b.order_id', $orderIds));
        }
        $bindings = $query->orderByDesc('b.id')->limit(25)->get(['b.order_id', 'i.reference as invoice']);
        $labels = $this->choices->byIds($org->id, array_values($bindings->pluck('order_id')->map(fn ($id): int => (int) $id)->all()));
        $result = [];
        foreach ($bindings as $binding) {
            $choice = $labels[(int) $binding->order_id] ?? null;
            if ($choice !== null) {
                $result[] = [...get_object_vars($choice), 'invoice' => $binding->invoice];
            }
        }

        return $result;
    }

    /** @return array<string,mixed> */
    public function selectedOrder(Organization $org, int $orderId): array
    {
        $order = $this->orders->find($org->id, $orderId);
        $link = DB::table('order_invoice_bindings as b')->join('invoices as i', fn ($j) => $j->on('i.organization_id', 'b.organization_id')->on('i.id', 'b.invoice_id'))
            ->where('b.organization_id', $org->id)->where('b.order_id', $orderId)->first(['i.reference as invoice', 'b.order_line_id']);
        abort_if($order === null || $link === null || (int) $link->order_line_id !== $order->lineId, 404);
        $billing = $this->billing->find($org->id, $orderId);

        return ['invoice' => $link->invoice, 'currentState' => $billing?->state, 'currentReceived' => $billing?->verifiedReceived,
            'activeHolds' => $this->holds->active($org->id, $orderId)?->activeCount];
    }
}
