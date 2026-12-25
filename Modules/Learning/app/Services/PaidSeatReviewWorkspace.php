<?php

namespace Modules\Learning\Services;

use App\Contracts\Finance\OrderSettlementAuthority;
use App\Contracts\Sales\AcceptedOrderChoices;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningOffering;

final readonly class PaidSeatReviewWorkspace
{
    public function __construct(private AcceptedOrderChoices $orders, private OrderSettlementAuthority $settlement) {}

    /** @return array<string,mixed> */
    public function load(Organization $organization, int $offeringId, ?int $seatId, int $page): array
    {
        $offering = LearningOffering::query()->where('organization_id', $organization->id)->whereKey($offeringId)->firstOrFail();
        abort_unless(DB::table('learning_paid_policies')->where('organization_id', $organization->id)->where('offering_id', $offeringId)->exists(), 404);
        $base = DB::table('learning_paid_seats as s')->join('users as u', 's.buyer_user_id', '=', 'u.id')
            ->where('s.organization_id', $organization->id)->where('s.offering_id', $offeringId)->where('s.state', '!=', 'claimed')
            ->select(['s.id', 's.reference', 's.order_id', 's.expires_at', 's.settlement_revision', 's.created_at', 'u.name as buyer'])
            ->selectRaw("CASE WHEN s.state = 'held' AND s.expires_at <= ? THEN 'expired' ELSE s.state END AS state", [now()])
            ->selectSub(DB::table('learning_paid_seat_reviews as r')->selectRaw('COALESCE(MAX(r.revision),0)')->whereColumn('r.organization_id', 's.organization_id')->whereColumn('r.seat_id', 's.id'), 'revision');
        $list = (clone $base)->orderBy('s.created_at')->orderBy('s.id')->paginate(20, ['*'], 'page', $page);
        $selected = $seatId === null ? null : (clone $base)->where('s.id', $seatId)->first();
        abort_if($seatId !== null && $selected === null, 404);
        $ids = array_map(fn ($r) => (int) $r->order_id, $list->items());
        if ($selected !== null) {
            $ids[] = (int) $selected->order_id;
        }
        $orders = $this->orders->byIds($organization->id, array_values(array_unique($ids)));
        $project = fn ($r) => ['id' => (int) $r->id, 'reference' => $r->reference, 'buyer' => $r->buyer, 'orderReference' => $orders[(int) $r->order_id]->reference ?? null, 'state' => $r->state, 'expiresAt' => $r->expires_at, 'createdAt' => $r->created_at, 'revision' => (int) $r->revision, 'latePaymentRecorded' => $r->settlement_revision !== null && in_array($r->state, ['review_required', 'finance_review', 'waitlisted'], true)];
        $detail = null;
        if ($selected !== null) {
            $payment = $this->settlement->find($organization->id, $selected->order_id);
            $detail = $project($selected) + ['paymentVerified' => $payment !== null, 'history' => DB::table('learning_paid_seat_reviews')->where('organization_id', $organization->id)->where('seat_id', $seatId)->orderByDesc('revision')->limit(50)->get(['revision', 'decision', 'reason', 'created_at'])->all()];
        }

        return ['offering' => ['id' => $offering->id, 'title' => $offering->title, 'capacity' => $offering->capacity], 'seats' => ['rows' => array_map($project, $list->items()), 'total' => $list->total(), 'page' => $list->currentPage(), 'lastPage' => $list->lastPage()], 'selected' => $detail];
    }
}
