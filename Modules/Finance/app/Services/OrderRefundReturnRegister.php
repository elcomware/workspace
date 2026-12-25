<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\Approvals;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OrderRefundReturnRegister
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly Approvals $approvals,
        private readonly OrderRefundReservations $reservations,
        private readonly OrderRefundReturnEvidence $evidence,
        private readonly OrderRefundNetSettlement $net,
    ) {}

    /**
     * Redacted recent return reviews of the already-selected case reservations.
     * Gross/net are read from authoritative verified evidence, not invoice status.
     *
     * @param  list<int>  $reservationIds
     * @return array<string,mixed>
     */
    public function selected(Organization $org, Membership $actor, int $orderId, array $reservationIds, bool $canReview): array
    {
        $enabled = config('finance-refund-review.return_enabled') === true;
        $rows = DB::table('order_refund_return_reviews as r')
            ->join('memberships as rq', fn ($j) => $j->on('rq.organization_id', 'r.organization_id')->on('rq.id', 'r.requester_id'))
            ->join('memberships as rv', fn ($j) => $j->on('rv.organization_id', 'r.organization_id')->on('rv.id', 'r.reviewer_id'))
            ->join('users as qu', 'qu.id', 'rq.user_id')->join('users as vu', 'vu.id', 'rv.user_id')
            ->leftJoin('order_refund_return_decisions as d', fn ($j) => $j->on('d.organization_id', 'r.organization_id')->on('d.review_id', 'r.id'))
            ->leftJoin('order_refund_adjustments as a', fn ($j) => $j->on('a.organization_id', 'r.organization_id')->on('a.review_id', 'r.id'))
            ->where('r.organization_id', $org->id)->whereIn('r.reservation_id', $reservationIds)
            ->select(['r.id', 'r.reservation_id', 'r.amount', 'r.currency', 'r.requested_at', 'd.decided_at', 'd.outcome', 'qu.name as requester', 'vu.name as reviewer', 'r.reviewer_id', 'r.reviewer_user_id', 'r.requester_user_id', 'a.verified_at'])
            ->selectRaw('row_number() over(partition by r.reservation_id order by r.id desc) as ordinal');
        $history = DB::query()->fromSub($rows, 'recent')->where('ordinal', '<=', 4)->orderBy('reservation_id')->orderByDesc('id')->get();
        $blocked = DB::table('order_refund_return_reviews as r')
            ->leftJoin('order_refund_return_decisions as d', fn ($j) => $j->on('d.organization_id', 'r.organization_id')->on('d.review_id', 'r.id'))
            ->where('r.organization_id', $org->id)->whereIn('r.reservation_id', $reservationIds)
            ->where(fn ($q) => $q->whereNull('d.outcome')->orWhere('d.outcome', '<>', 'declined'))
            ->distinct()->pluck('r.reservation_id')->map(fn ($id): int => (int) $id)->all();
        $net = $enabled || $history->isNotEmpty() ? $this->net->find($org->id, $orderId) : null;
        $byReservation = [];
        foreach ($history as $row) {
            $id = (int) $row->reservation_id;
            // An approved review alone is not a verified returned amount. The net
            // read checks every adjustment against current independently matched evidence.
            $status = $row->outcome === 'approved'
                ? ($net !== null && $row->verified_at !== null ? 'verified' : 'unavailable')
                : ($row->outcome ?? 'pending');
            if ((int) $row->ordinal <= 3) {
                $byReservation[$id]['history'][] = ['id' => (int) $row->id, 'status' => $status, 'amount' => (string) $row->amount,
                    'currency' => $row->currency, 'requested' => $row->requested_at, 'decided' => $row->decided_at,
                    'verifiedAt' => $status === 'verified' ? $row->verified_at : null, 'requester' => $row->requester, 'reviewer' => $row->reviewer,
                    'canReview' => $canReview && $status === 'pending' && (int) $row->reviewer_id === $actor->id && (int) $row->reviewer_user_id === $actor->user_id && (int) $row->requester_user_id !== $actor->user_id];
            }
            $byReservation[$id]['hasMore'] = (int) $row->ordinal > 3;
        }

        return ['enabled' => $enabled, 'net' => $net === null ? null : ['gross' => $net->grossReceived, 'returned' => $net->verifiedReturned, 'net' => $net->netReceived, 'currency' => $net->currency, 'minorUnits' => $net->minorUnits],
            'blocked' => $blocked, 'records' => $byReservation];
    }

    /**
     * Protected, bounded exact reference selection. Browser receives no raw database
     * identities or binding, and the service revalidates on submit.
     *
     * @return list<array<string,mixed>>
     */
    public function sources(Organization $org, Membership $actor, int $reservationId, string $reference): array
    {
        return DB::transaction(function () use ($org, $actor, $reservationId, $reference): array {
            if (DB::getDriverName() !== 'pgsql' || config('finance-refund-review.return_enabled') !== true) {
                $this->invalid();
            }
            [$reservation, $original] = $this->reservations->approvedSource($org, $reservationId);
            $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            if (! is_numeric($reservation->amount)) {
                $this->invalid();
            }
            $rows = DB::table('bank_transactions as t')
                ->join('bank_accounts as b', fn ($j) => $j->on('b.organization_id', 't.organization_id')->on('b.id', 't.bank_id'))
                ->join('bank_transaction_matches as m', fn ($j) => $j->on('m.organization_id', 't.organization_id')->on('m.bank_transaction_id', 't.id'))
                ->join('journal_entries as e', fn ($j) => $j->on('e.organization_id', 't.organization_id')->on('e.id', 't.entry_id'))
                ->where('t.organization_id', $org->id)->where('b.legal_entity_id', $reservation->seller_id)->where('b.currency', $reservation->currency)
                ->where('e.legal_entity_id', $reservation->seller_id)->where('e.status', 'posted')->whereNull('e.reversal_of_id')
                ->where('t.amount', bcsub('0', $reservation->amount, 4))->whereRaw('lower(trim(t.reference)) = lower(?)', [trim($reference)])
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('order_refund_adjustments as a')->whereColumn('a.organization_id', 't.organization_id')->where(fn ($w) => $w->whereColumn('a.bank_transaction_id', 't.id')->orWhere('a.reservation_id', $reservationId)))
                ->orderByDesc('t.booked_on')->orderBy('t.id')->limit(6)->get(['t.id', 't.bank_id', 'b.name', 'b.masked_number']);
            if ($rows->count() > 5) {
                $this->invalid();
            }
            $reviewers = $this->approvals->configurationReviewers($org->id, $actor->user_id, $actor->user_id);
            $sources = [];
            foreach ($rows as $row) {
                $source = $this->evidence->source($reservation, $original, (int) $row->bank_id, (int) $row->id, true);
                if ($source === null) {
                    continue;
                }
                $eligible = array_values(array_filter($reviewers, fn ($reviewer) => ! in_array($reviewer['id'], [$source->postedBy, $source->matchedBy], true)));
                if ($eligible !== []) {
                    $sources[] = ['bankId' => $source->bankId, 'transactionId' => $source->transactionId, 'bank' => $row->name, 'maskedNumber' => $row->masked_number,
                        'bookedOn' => $source->bookedOn, 'amount' => $reservation->amount, 'currency' => $reservation->currency, 'minorUnits' => $reservation->minor_units, 'reviewers' => $eligible];
                }
            }

            return $sources;
        });
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['refund' => __('Review the independently matched outgoing return and approved refund reservation.')]);
    }
}
