<?php

namespace Modules\Finance\Services;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Finance\Models\OrderDisputeCase;
use Modules\Finance\Models\OrderRefundReservation;
use Modules\Finance\Models\OrderRefundReservationDecision;

/** Case release is never permitted over a pending or approved unresolved refund reservation. */
final class OrderRefundHoldRestrictions
{
    public function __construct(private readonly OrderRefundReservationEvidence $evidence) {}

    public function canRelease(int $organizationId, int $caseId): bool
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Refund hold restriction requires the caller transaction.');
        }
        if (DB::getDriverName() !== 'pgsql' || Organization::query()->whereKey($organizationId)->lockForUpdate()->first() === null
            || ! OrderDisputeCase::query()->where('organization_id', $organizationId)->whereKey($caseId)->exists()) {
            return false;
        }
        $reservations = OrderRefundReservation::query()->where('organization_id', $organizationId)->where('case_id', $caseId)->limit(101)->get();
        if ($reservations->count() > 100) {
            return false;
        }
        $decisions = OrderRefundReservationDecision::query()->where('organization_id', $organizationId)->whereIn('reservation_id', $reservations->modelKeys())->get()->keyBy('reservation_id');
        foreach ($reservations as $reservation) {
            if ($this->evidence->state($reservation, $decisions->get($reservation->id)) !== 'declined') {
                return false;
            }
        }

        return true;
    }
}
