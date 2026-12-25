<?php

namespace Tests\Support\Commerce;

use App\Contracts\Commerce\HostedCheckout;
use App\Contracts\Commerce\HostedCheckoutResolver;
use LogicException;

/** Tests only; new reservation/claim must resolve the selected adapter, never a direct default. */
trait HostedCheckoutResolverFixture
{
    private function useHostedCheckout(HostedCheckout $checkout): void
    {
        $this->app->instance(HostedCheckoutResolver::class, new class($checkout) implements HostedCheckoutResolver
        {
            public function __construct(private readonly HostedCheckout $checkout) {}

            public function selected(): HostedCheckout
            {
                return $this->checkout;
            }

            public function forProvider(string $provider): HostedCheckout
            {
                throw new LogicException('Historical provider confirmation is outside this test.');
            }
        });
    }
}
