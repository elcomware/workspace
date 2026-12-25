<?php

namespace Modules\Finance\Services;

use Illuminate\Support\Facades\DB;

final class BuyerCheckoutGate
{
    public static function releaseSeconds(): ?int
    {
        $seconds = config('finance-hosted-checkout.buyer_release_seconds');

        return is_int($seconds) && $seconds >= 30 && $seconds <= 900 ? $seconds : null;
    }

    /**
     * Re-read mutable runtime configuration after preparation.
     *
     * @phpstan-impure
     */
    public static function enabled(): bool
    {
        return self::queueAvailable() && config('finance-hosted-checkout.buyer_enabled') === true
            && config('finance-hosted-checkout.dispatch_enabled') === true && self::releaseSeconds() !== null;
    }

    public static function confirmationEnabled(): bool
    {
        return self::queueAvailable() && config('finance-hosted-checkout.confirmation_enabled') === true;
    }

    private static function queueAvailable(): bool
    {
        $queue = config('queue.connections.commerce_checkout_database');

        return DB::getDriverName() === 'pgsql' && is_array($queue) && ($queue['driver'] ?? null) === 'database'
            && array_key_exists('connection', $queue) && $queue['connection'] === null && ($queue['table'] ?? null) === 'jobs'
            && ($queue['queue'] ?? null) === 'commerce-checkout' && ($queue['after_commit'] ?? null) === false;
    }
}
