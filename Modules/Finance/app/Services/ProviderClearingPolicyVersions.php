<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\Approvals;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\ConfigurationApproval;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Commerce\CheckoutContext;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\ProviderClearingPolicyVersion;

/** Independently reviewed seller/provider accounting setup; does not create a chart account or payment. */
final class ProviderClearingPolicyVersions
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly Approvals $approvals,
        private readonly AuditTrail $audit,
        private readonly LegalEntities $entities,
        private readonly ProviderClearingEvidence $evidence,
    ) {}

    public function submit(Organization $org, Membership $actor, int $sellerId, CheckoutContext $context, int $clearingId, int $receivableId, string $from, ?string $to, int $reviewerId, ?int $expectedLatest): ProviderClearingPolicyVersion
    {
        return DB::transaction(function () use ($org, $actor, $sellerId, $context, $clearingId, $receivableId, $from, $to, $reviewerId, $expectedLatest): ProviderClearingPolicyVersion {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $seller = $this->seller($org, $sellerId);
            $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            if (! ProviderClearingEvidence::validContext($context) || ! self::date($from) || $from < now('UTC')->toDateString()
                || ($to !== null && (! self::date($to) || $to < $from))
                || $this->evidence->clearing($org->id, $seller, $clearingId, $receivableId, true, true) === null) {
                $this->invalid();
            }
            $scope = $this->scope($org->id, $sellerId, $seller->currency, $context);
            $previous = (clone $scope)->latest('version')->first();
            if ($previous?->id !== $expectedLatest || $previous?->status === 'pending') {
                $this->invalid();
            }
            $this->noOverlap($scope, $from, $to);
            $reviewer = Membership::query()->where('organization_id', $org->id)->whereKey($reviewerId)->first();
            if ($reviewer === null || $reviewer->user_id === $actor->user_id
                || ! in_array($reviewerId, array_column($this->approvals->configurationReviewers($org->id, $actor->user_id, $actor->user_id, onlyId: $reviewerId), 'id'), true)) {
                $this->invalid();
            }
            $this->access->lockGlobalPermission($org, $reviewer, 'finance.manage');
            $version = ProviderClearingPolicyVersion::create([
                'organization_id' => $org->id, 'legal_entity_id' => $sellerId, 'provider' => $context->provider, 'merchant' => $context->merchant,
                'mode' => $context->mode, 'currency' => $seller->currency, 'version' => ($previous->version ?? 0) + 1,
                'clearing_account_id' => $clearingId, 'receivable_account_id' => $receivableId, 'effective_from' => $from, 'effective_to' => $to,
                'author_id' => $actor->id, 'reviewer_id' => $reviewerId, 'status' => 'pending',
            ]);
            $binding = ProviderClearingEvidence::binding($version);
            $approval = $this->approvals->openConfiguration($org, $actor, $reviewerId, new ConfigurationApproval($binding, $actor->user_id));
            $version->forceFill(['binding' => $binding, 'approval_id' => $approval])->save();
            $this->record($org, $actor, $version, 'submitted');

            return $version;
        });
    }

    /** Review details from a protected named reviewer only. No provider credentials are accepted or stored. */
    public function review(Organization $org, Membership $actor, int $sellerId, int $id): ProviderClearingPolicyVersion
    {
        return DB::transaction(function () use ($org, $actor, $sellerId, $id): ProviderClearingPolicyVersion {
            $actor = $this->access->lockGlobalPermission($org, $actor, 'access.manage');
            $version = $this->version($org, $sellerId, $id);
            abort_unless($version->reviewer_id === $actor->id && $version->status === 'pending', 404);
            $this->assertBinding($version);
            $this->record($org, $actor, $version, 'opened');

            return $version;
        });
    }

    public function decide(Organization $org, Membership $actor, int $sellerId, int $id, string $binding, string $decision): ProviderClearingPolicyVersion
    {
        return DB::transaction(function () use ($org, $actor, $sellerId, $id, $binding, $decision): ProviderClearingPolicyVersion {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $seller = $this->seller($org, $sellerId);
            $actor = $this->access->lockGlobalPermission($org, $actor, 'access.manage');
            $version = $this->version($org, $sellerId, $id);
            abort_unless($version->reviewer_id === $actor->id, 404);
            $this->assertBinding($version);
            if ($version->status !== 'pending' || ! in_array($decision, ['approved', 'rejected'], true) || ! hash_equals((string) $version->binding, $binding)) {
                $this->invalid();
            }
            if ($decision === 'approved') {
                $account = $this->evidence->clearing($org->id, $seller, $version->clearing_account_id, $version->receivable_account_id, true, true);
                if ($account === null || $version->currency !== $seller->currency
                    || ($version->effective_to !== null && $version->effective_to->toDateString() < now('UTC')->toDateString())) {
                    $this->invalid();
                }
                $this->noOverlap($this->scope($org->id, $sellerId, $version->currency, new CheckoutContext($version->provider, $version->merchant, $version->mode)),
                    $version->effective_from->toDateString(), $version->effective_to?->toDateString());
                if ($account->role === null) {
                    $account->forceFill(['role' => ProviderClearingEvidence::ROLE])->save();
                    $this->audit->record($org, $actor, 'finance.provider_clearing.classified', 'ledger_account', $account->id, ['policy_id' => $version->id]);
                }
            }
            $approved = $this->approvals->decideConfiguration($org, $actor, (int) $version->approval_id, $binding, $decision);
            if ($approved !== $decision) {
                $this->invalid();
            }
            $version->forceFill(['status' => $decision, 'decided_at' => now()])->save();
            $this->record($org, $actor, $version, $decision);

            return $version;
        });
    }

    public function revoke(Organization $org, Membership $actor, int $sellerId, int $id): ProviderClearingPolicyVersion
    {
        return DB::transaction(function () use ($org, $actor, $sellerId, $id): ProviderClearingPolicyVersion {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $this->seller($org, $sellerId);
            $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $version = $this->version($org, $sellerId, $id);
            if ($version->status !== 'approved') {
                $this->invalid();
            }
            $version->forceFill(['status' => 'revoked', 'revoked_at' => now(), 'revoked_by' => $actor->id])->save();
            $this->record($org, $actor, $version, 'revoked');
            // The clearing classification is permanent historical accounting identity.

            return $version;
        });
    }

    private function seller(Organization $org, int $sellerId): LegalEntitySummary
    {
        $seller = $this->entities->lock($org->id, $sellerId);
        abort_if($seller === null, 404);

        return $seller;
    }

    private function version(Organization $org, int $sellerId, int $id): ProviderClearingPolicyVersion
    {
        return ProviderClearingPolicyVersion::query()->where('organization_id', $org->id)->where('legal_entity_id', $sellerId)->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /** @return Builder<ProviderClearingPolicyVersion> */
    private function scope(int $orgId, int $sellerId, string $currency, CheckoutContext $context): Builder
    {
        return ProviderClearingPolicyVersion::query()->where('organization_id', $orgId)->where('legal_entity_id', $sellerId)
            ->where('provider', $context->provider)->where('merchant', $context->merchant)->where('mode', $context->mode)->where('currency', $currency);
    }

    /** @param Builder<ProviderClearingPolicyVersion> $scope */
    private function noOverlap(Builder $scope, string $from, ?string $to): void
    {
        if ($scope->where('status', 'approved')->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('effective_from', '<=', $to))->exists()) {
            $this->invalid();
        }
    }

    private function assertBinding(ProviderClearingPolicyVersion $version): void
    {
        if ($version->binding === null || $version->approval_id === null || ! hash_equals($version->binding, ProviderClearingEvidence::binding($version))) {
            $this->invalid();
        }
        $approval = $this->approvals->configurationState($version->organization_id, $version->approval_id, $version->binding);
        if ($approval === null || $approval['status'] !== $version->status || $approval['requesterId'] !== $version->author_id || $approval['reviewerId'] !== $version->reviewer_id) {
            $this->invalid();
        }
    }

    private function record(Organization $org, Membership $actor, ProviderClearingPolicyVersion $version, string $state): void
    {
        $this->audit->record($org, $actor, 'finance.provider_clearing.'.$state, 'provider_clearing_policy', $version->id, [
            'seller_id' => $version->legal_entity_id, 'clearing_account_id' => $version->clearing_account_id,
            'receivable_account_id' => $version->receivable_account_id, 'version' => $version->version,
        ]);
    }

    private static function date(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) === 1 && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4));
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['policy' => __('Choose an independently reviewed provider clearing account and valid dates.')]);
    }
}
