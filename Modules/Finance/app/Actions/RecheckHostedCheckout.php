<?php

namespace Modules\Finance\Actions;

use App\Contracts\Commerce\CheckoutStatus;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\HostedCheckoutCaptureObservation;
use Modules\Finance\Models\HostedCheckoutRecheck;
use Modules\Finance\Models\HostedCheckoutReservation;
use Modules\Finance\Models\HostedCheckoutSession;
use Modules\Finance\Services\CheckoutDatabaseBoundary;

/** A durable cooldown precedes every queued authoritative read. Never retries an ambiguous create. */
final class RecheckHostedCheckout
{
    public const MAX_AUTOMATIC_CHECKS = 8;

    public function __construct(private readonly ConfirmHostedCheckout $confirm) {}

    public function handle(int $organizationId, int $reservationId, bool $automatic = false): void
    {
        if (! self::enabled($automatic) || $organizationId < 1 || $reservationId < 1) {
            return;
        }
        $claim = DB::transaction(function () use ($organizationId, $reservationId, $automatic): ?HostedCheckoutRecheck {
            if (Organization::query()->whereKey($organizationId)->lockForUpdate()->first() === null) {
                return null;
            }
            // Preserve bounded retry even if a stored session temporarily fails exact vault authorization.
            // No secret is read here; ConfirmHostedCheckout independently verifies the entire pinned identity.
            $reservation = HostedCheckoutReservation::query()->where('organization_id', $organizationId)->whereKey($reservationId)
                ->where('mode', 'sandbox')->whereIn('state', ['session_ready', 'uncertain'])->first(['id']);
            $session = $reservation === null ? null : HostedCheckoutSession::query()->where('organization_id', $organizationId)
                ->where('reservation_id', $reservationId)->first(['id']);
            if ($session === null || HostedCheckoutCaptureObservation::query()
                ->where('organization_id', $organizationId)->where('reservation_id', $reservationId)->exists()) {
                return null;
            }
            $row = HostedCheckoutRecheck::query()->where('organization_id', $organizationId)->where('reservation_id', $reservationId)->first();
            $now = now();
            if ($row !== null && ($row->session_id !== $session->id || $row->last_checked_at->copy()->addMinute()->gt($now)
                || ($automatic && ($row->attempts >= self::MAX_AUTOMATIC_CHECKS || $row->next_check_at === null || $row->next_check_at->gt($now))))) {
                return null;
            }
            $count = ($row->attempts ?? 0) + 1;
            $next = $count >= self::MAX_AUTOMATIC_CHECKS ? null : $now->copy()->addSeconds(min(3600, 60 * (2 ** ($count - 1))));
            $row ??= new HostedCheckoutRecheck(['organization_id' => $organizationId, 'reservation_id' => $reservationId, 'session_id' => $session->id]);
            $row->fill(['attempts' => $count, 'last_checked_at' => $now, 'next_check_at' => $next, 'last_status' => 'checking'])->save();

            return $row;
        });
        if ($claim === null || ! CheckoutDatabaseBoundary::outsideTransaction() || ($automatic && config('finance-hosted-checkout.reconciliation_enabled') !== true)) {
            return;
        }
        // Actual pinned GET outside the lock. The committed due time survives worker death.
        $status = $this->confirm->handle($organizationId, $reservationId);
        $update = ['last_status' => $status->value ?? 'unavailable'];
        if ($status !== null && $status !== CheckoutStatus::Pending) {
            $update['next_check_at'] = null;
        }
        // A late result must not overwrite a newer attempt.
        HostedCheckoutRecheck::query()->where('organization_id', $organizationId)->whereKey($claim->id)->where('attempts', $claim->attempts)->update($update);
    }

    public static function enabled(bool $automatic = false): bool
    {
        return CheckoutDatabaseBoundary::outsideTransaction() && DB::getDriverName() === 'pgsql'
            && config('finance-hosted-checkout.confirmation_enabled') === true
            && (! $automatic || config('finance-hosted-checkout.reconciliation_enabled') === true);
    }
}
