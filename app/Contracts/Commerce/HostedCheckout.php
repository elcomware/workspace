<?php

namespace App\Contracts\Commerce;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullHostedCheckout::class)]
interface HostedCheckout
{
    public function enabled(): bool;

    /** General configured availability, not eligibility for a particular currency. */
    public function context(): ?CheckoutContext;

    /** New attempts must capture a context for the accepted currency. No network call. */
    public function contextForCurrency(string $currency): ?CheckoutContext;

    /** Caller must durably claim a single attempt before making this non-idempotent request. */
    public function create(CheckoutRequest $request, CheckoutContext $context): CheckoutSession;

    /** Use the provider identity from the stored attempt, not from browser or notification input. */
    public function confirm(CheckoutRequest $request, CheckoutIdentity $identity): CheckoutStatus;

    /** Authoritative exact checked facts; completed requires identifiable full capture evidence, never inferred time. */
    public function confirmEvidence(CheckoutRequest $request, CheckoutIdentity $identity): CheckoutConfirmation;

    /**
     * Return only a provider-checked trigger to look up an already stored attempt and confirm.
     * This never authorises a payment or a new attempt.
     *
     * @param  array<string, mixed>  $payload
     */
    public function notificationIdentity(array $payload): ?CheckoutIdentity;
}
