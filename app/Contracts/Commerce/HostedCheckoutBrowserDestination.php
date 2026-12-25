<?php

namespace App\Contracts\Commerce;

/** Provider-specific deterministic browser destination; no transport or payment assertion. */
interface HostedCheckoutBrowserDestination
{
    public function supportsBrowserDestination(CheckoutContext $context): bool;

    public function browserDestination(#[\SensitiveParameter] CheckoutIdentity $identity): ?string;
}
