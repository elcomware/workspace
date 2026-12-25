<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Commerce\CheckoutUnavailable;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Actions\CreateReviewedOrderInvoice;
use Modules\Finance\Actions\PostReviewedOrderReceivable;
use Modules\Finance\Actions\ReserveHostedCheckout;
use Modules\Finance\Models\AutomaticCheckoutExecution;
use Modules\Finance\Models\HostedCheckoutReservation;
use Modules\Finance\Models\OrderInvoiceBinding;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Trusted buyer-preparation boundary. All exact Finance writes commit together, without provider I/O. */
final class AutomaticBuyerCheckoutPreparation
{
    public function __construct(
        private readonly AutomaticCheckoutExecutionAuthority $authority,
        private readonly HostedCheckoutSessionVault $vault,
        private readonly CreateReviewedOrderInvoice $invoices,
        private readonly PostReviewedOrderReceivable $receivables,
        private readonly ReserveHostedCheckout $reservations,
        private readonly AuditTrail $audit,
    ) {}

    public function eligible(Organization $org, User $buyer, int $orderId): bool
    {
        if (! CheckoutDatabaseBoundary::outsideTransaction() || DB::getDriverName() !== 'pgsql') {
            return false;
        }
        try {
            return DB::transaction(function () use ($org, $buyer, $orderId): bool {
                if (Organization::query()->whereKey($org->id)->lockForUpdate()->first() === null) {
                    return false;
                }
                $current = $this->authority->forBuyer($org, $buyer, $orderId);

                return $current !== null && ! OrderInvoiceBinding::query()->where('organization_id', $org->id)->where('order_id', $orderId)->exists();
            });
        } catch (ValidationException|HttpException) {
            return false;
        }
    }

    public function prepare(Organization $org, User $buyer, int $orderId): ?HostedCheckoutReservation
    {
        if (! CheckoutDatabaseBoundary::outsideTransaction() || DB::getDriverName() !== 'pgsql') {
            return null;
        }
        try {
            return DB::transaction(function () use ($org, $buyer, $orderId): ?HostedCheckoutReservation {
                if (Organization::query()->whereKey($org->id)->lockForUpdate()->first() === null) {
                    return null;
                }
                $execution = AutomaticCheckoutExecution::query()->where('organization_id', $org->id)->where('order_id', $orderId)->lockForUpdate()->first();
                if ($execution !== null) {
                    if ($execution->buyer_user_id !== $buyer->id) {
                        return null;
                    }
                    $permit = AutomaticCheckoutExecutionPermit::authorize($this->authority, $org, $execution);
                    if (! $this->vault->prepareLookupWitness()) {
                        return null;
                    }

                    return $this->reservations->handleAutomatic($org, $permit);
                }
                $permit = AutomaticCheckoutExecutionPermit::open($this->authority, $this->vault, $org, $buyer, $orderId);
                if ($permit === null) {
                    return null;
                }
                $this->invoices->handleAutomatic($org, $permit);
                $this->receivables->handleAutomatic($org, $permit);
                $reservation = $this->reservations->handleAutomatic($org, $permit);
                $this->audit->record($org, null, 'finance.automatic_checkout.prepared', 'automatic_checkout_execution', $permit->id, [
                    'order_id' => $orderId, 'policy_id' => $permit->policy_id, 'reservation_id' => $reservation->id,
                ]);

                return $reservation;
            });
        } catch (ValidationException|CheckoutUnavailable|HttpException) {
            return null;
        }
    }
}
