<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Access\Approvals;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Finance\ProviderClearingPolicies;
use App\Contracts\Finance\ProviderClearingPolicySnapshot;
use App\Models\Organization;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Finance\Models\ProviderClearingPolicyVersion;
use Modules\Finance\Services\ProviderClearingEvidence;

final class ApprovedProviderClearingPolicies implements ProviderClearingPolicies
{
    public function __construct(private readonly LegalEntities $entities, private readonly Approvals $approvals, private readonly ProviderClearingEvidence $evidence) {}

    public function find(int $organizationId, int $sellerId, string $currency, CheckoutContext $context, string $capturedAt): ?ProviderClearingPolicySnapshot
    {
        return $this->resolve($organizationId, $sellerId, $currency, $context, $capturedAt, false);
    }

    public function lock(int $organizationId, int $sellerId, string $currency, CheckoutContext $context, string $capturedAt): ?ProviderClearingPolicySnapshot
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Provider clearing policy lock requires an open transaction.');
        }
        if (DB::getDriverName() !== 'pgsql' || Organization::query()->whereKey($organizationId)->lockForUpdate()->first() === null) {
            return null;
        }

        return $this->resolve($organizationId, $sellerId, $currency, $context, $capturedAt, true);
    }

    private function resolve(int $organizationId, int $sellerId, string $currency, CheckoutContext $context, string $capturedAt, bool $lock): ?ProviderClearingPolicySnapshot
    {
        if (DB::getDriverName() !== 'pgsql' || config('finance-provider-capture.enabled') !== true || ! ProviderClearingEvidence::validContext($context)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $capturedAt);
        if ($date === false || $date->format('Y-m-d\TH:i:sP') !== $capturedAt || $date->getTimestamp() > now()->getTimestamp()) {
            return null;
        }
        $day = $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
        $seller = $lock ? $this->entities->lock($organizationId, $sellerId) : $this->entities->find($organizationId, $sellerId);
        if ($seller === null || $seller->currency !== $currency || $seller->status !== 'active') {
            return null;
        }
        $rows = ProviderClearingPolicyVersion::query()->where('organization_id', $organizationId)->where('legal_entity_id', $sellerId)
            ->where('provider', $context->provider)->where('merchant', $context->merchant)->where('mode', $context->mode)->where('currency', $currency)
            ->where('status', 'approved')->whereNull('revoked_at')->where('effective_from', '<=', $day)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $day))->when($lock, fn ($q) => $q->lockForUpdate())->limit(2)->get();
        $version = $rows->first();
        if ($rows->count() !== 1 || $version === null || $version->approval_id === null || $version->binding === null || $version->decided_at === null
            || $version->decided_at->getTimestamp() > $date->getTimestamp() || ! hash_equals($version->binding, ProviderClearingEvidence::binding($version))
            || $this->evidence->clearing($organizationId, $seller, $version->clearing_account_id, $version->receivable_account_id, false, $lock) === null) {
            return null;
        }
        $approval = $this->approvals->configurationState($organizationId, $version->approval_id, $version->binding);
        if ($approval === null || $approval['status'] !== 'approved' || $approval['decidedAt'] === null
            || $approval['requesterId'] !== $version->author_id || $approval['reviewerId'] !== $version->reviewer_id) {
            return null;
        }

        $decisionAt = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $approval['decidedAt']);
        if ($decisionAt === false || $decisionAt->getTimestamp() > $date->getTimestamp()) {
            return null;
        }

        return new ProviderClearingPolicySnapshot($version->id, $organizationId, $sellerId, $context, $currency, $version->version,
            $version->clearing_account_id, $version->receivable_account_id, $version->approval_id, $version->effective_from->toDateString(), $version->effective_to?->toDateString());
    }
}
