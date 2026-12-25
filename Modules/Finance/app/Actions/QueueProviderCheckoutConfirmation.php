<?php

namespace Modules\Finance\Actions;

use App\Contracts\Commerce\HostedCheckoutResolver;
use Modules\Finance\Jobs\ConfirmHostedCheckoutJob;
use Modules\Finance\Services\HostedCheckoutSessionVault;
use Throwable;

/** Trusted internal notification trigger only. No public route, no assertion of funds or creation. */
final class QueueProviderCheckoutConfirmation
{
    public function __construct(private readonly HostedCheckoutResolver $providers, private readonly HostedCheckoutSessionVault $vault) {}

    /** @param array<string,mixed> $payload */
    public function handle(string $provider, #[\SensitiveParameter] array $payload): bool
    {
        if (! RecheckHostedCheckout::enabled() || preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/', $provider) !== 1 || count($payload) > 32) {
            return false;
        }
        try {
            $identity = $this->providers->forProvider($provider)->notificationIdentity($payload);
            if ($identity === null || $identity->provider !== $provider || $identity->mode !== 'sandbox') {
                return false;
            }
            $locator = $this->vault->locate($identity);
            $actual = $locator === null ? null : $this->vault->confirmationAttempt($locator->organizationId, $locator->reservationId);
            if ($locator === null || $actual === null || $actual->sessionId !== $locator->sessionId || $actual->identity != $identity) {
                return false;
            }
            ConfirmHostedCheckoutJob::dispatch($locator->organizationId, $locator->reservationId);

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
