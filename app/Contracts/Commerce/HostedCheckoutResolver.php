<?php

namespace App\Contracts\Commerce;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullHostedCheckoutResolver::class)]
interface HostedCheckoutResolver
{
    /** Resolve the current configuration for new attempts only. */
    public function selected(): HostedCheckout;

    /** Resolve old attempts from their persisted identity, independent of today's selection. */
    public function forProvider(string $provider): HostedCheckout;
}
