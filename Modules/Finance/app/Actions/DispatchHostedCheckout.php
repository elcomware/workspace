<?php

namespace Modules\Finance\Actions;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Services\CheckoutDatabaseBoundary;
use Modules\Finance\Services\CheckoutDispatchAuthority;
use Modules\Finance\Services\CheckoutDispatchPermit;
use Modules\Finance\Services\HostedCheckoutSessionLocator;
use Modules\Finance\Services\HostedCheckoutSessionVault;
use Throwable;

/** Internal one-shot worker boundary. No route, client amount, callback assertion, redirect or accounting side effect. */
final class DispatchHostedCheckout
{
    public function __construct(private readonly ClaimHostedCheckout $claims, private readonly CheckoutDispatchAuthority $authority, private readonly HostedCheckoutSessionVault $vault) {}

    public function handle(Organization $organization, User $buyer, int $orderId): ?HostedCheckoutSessionLocator
    {
        if (DB::transactionLevel() !== 0 || DB::getDriverName() !== 'pgsql' || config('finance-hosted-checkout.dispatch_enabled') !== true) {
            return null;
        }
        try {
            $permit = $this->claims->handle($organization, $buyer, $orderId);
        } catch (Throwable) {
            // No permit was returned. A committed ambiguous claim, if any, can never be replayed.
            return null;
        }
        if ($permit === null) {
            return null;
        }
        try {
            $provider = $this->authority->provider($organization, $buyer, $permit);
            if ($provider === null || ! CheckoutDatabaseBoundary::outsideTransaction()) {
                $this->hold($permit);

                return null;
            }
            // Exactly one external create from the fresh committed, current, sandbox-only permit.
            // A lost response is ambiguous, not permission to retry.
            $created = $provider->create($permit->request, $permit->context);
            $locator = $this->vault->attach($permit->organizationId, $permit->reservationId, $created);
            if ($locator === null) {
                $this->hold($permit);
            }

            return $locator;
        } catch (Throwable) {
            // Do not include adapter error text, token, URL, request bodies or customer information in logs.
            $this->hold($permit);

            return null;
        }
    }

    private function hold(CheckoutDispatchPermit $permit): void
    {
        if (DB::transactionLevel() !== 0) {
            return;
        }
        try {
            $this->vault->markUncertain($permit->organizationId, $permit->reservationId);
        } catch (Throwable) {
            // DB temporarily unavailable: the existing durable dispatching state still denies another create.
        }
    }
}
