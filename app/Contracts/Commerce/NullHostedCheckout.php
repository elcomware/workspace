<?php

namespace App\Contracts\Commerce;

final class NullHostedCheckout implements HostedCheckout
{
    public function enabled(): bool
    {
        return false;
    }

    public function context(): ?CheckoutContext
    {
        return null;
    }

    public function contextForCurrency(string $currency): ?CheckoutContext
    {
        return null;
    }

    public function create(CheckoutRequest $request, CheckoutContext $context): CheckoutSession
    {
        throw new CheckoutUnavailable('Hosted checkout is not available.');
    }

    public function confirm(CheckoutRequest $request, CheckoutIdentity $identity): CheckoutStatus
    {
        throw new CheckoutUnavailable('Hosted checkout is not available.');
    }

    public function confirmEvidence(CheckoutRequest $request, CheckoutIdentity $identity): CheckoutConfirmation
    {
        throw new CheckoutUnavailable('Hosted checkout is not available.');
    }

    public function notificationIdentity(array $payload): ?CheckoutIdentity
    {
        return null;
    }
}
