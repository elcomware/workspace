<?php

namespace Modules\Finance\Services;

use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Finance\ProviderClearingPolicies;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Resolves an unambiguous accounting date and protected mapping; timing facts alone never authorize settlement. */
final class ProviderCaptureAccountingPolicy
{
    public function __construct(private readonly ProviderClearingPolicies $policies) {}

    /** Caller owns transaction and organization/seller scope; no guessed capture instant. */
    public function lock(int $orgId, int $sellerId, string $currency, CheckoutContext $context, string $possibleCaptureFrom, string $observedAt, ?string $providerCapturedAt, string $timingBasis): ?ProviderCapturePolicyWindow
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Capture accounting policy requires an open transaction.');
        }
        if (DB::getDriverName() !== 'pgsql') {
            return null;
        }
        $from = self::utc($possibleCaptureFrom);
        $observed = self::utc($observedAt);
        if ($from === null || $observed === null || $from > $observed || $observed->getTimestamp() > now()->getTimestamp()) {
            return null;
        }
        if ($timingBasis === 'provider_captured') {
            $captured = $providerCapturedAt === null ? null : self::utc($providerCapturedAt);
            if ($captured === null || $captured < $from || $captured > $observed) {
                return null;
            }
            $policy = $this->policies->lock($orgId, $sellerId, $currency, $context, $providerCapturedAt);
            $postingDate = $captured->format('Y-m-d');
        } elseif ($timingBasis === 'verified_observed') {
            // Provider supplied no actual captured instant. Only a single UTC date and
            // the same protected immutable policy covering the entire possible window
            // can be posted automatically. Otherwise preserve the observation for review.
            if ($providerCapturedAt !== null || $from->format('Y-m-d') !== $observed->format('Y-m-d')) {
                return null;
            }
            $policy = $this->policies->lock($orgId, $sellerId, $currency, $context, $possibleCaptureFrom);
            $end = $this->policies->lock($orgId, $sellerId, $currency, $context, $observedAt);
            if ($policy === null || $end === null || $policy != $end) {
                return null;
            }
            $postingDate = $observed->format('Y-m-d');
        } else {
            return null;
        }
        if ($policy === null || $policy->organizationId !== $orgId || $policy->sellerId !== $sellerId || $policy->currency !== $currency || $policy->context != $context
            || $policy->id < 1 || $policy->version < 1 || $policy->approvalId < 1 || $policy->clearingAccountId < 1 || $policy->receivableAccountId < 1 || $policy->clearingAccountId === $policy->receivableAccountId) {
            return null;
        }

        return new ProviderCapturePolicyWindow($policy, $postingDate, $possibleCaptureFrom, $observedAt, $providerCapturedAt, $timingBasis);
    }

    private static function utc(string $value): ?DateTimeImmutable
    {
        $time = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $value);

        return $time !== false && $time->format('Y-m-d\TH:i:sP') === $value && $time->getOffset() === 0 ? $time : null;
    }
}
