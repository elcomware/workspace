<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\Approvals;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Jurisdictions\JurisdictionPacks;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\JournalLine;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Models\ProviderClearingPolicyVersion;

/** No account is created or reassigned from an existing accounting role. */
final class ProviderClearingEvidence
{
    public const string ROLE = 'provider_clearing';

    public function __construct(private readonly JurisdictionPacks $packs, private readonly Approvals $approvals) {}

    public static function validContext(CheckoutContext $context): bool
    {
        return preg_match('/^[a-z][a-z0-9_-]{1,39}$/D', $context->provider) === 1
            && preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{1,127}$/D', $context->merchant) === 1
            && in_array($context->mode, ['sandbox', 'live'], true);
    }

    public function clearing(int $orgId, LegalEntitySummary $seller, int $clearingId, int $receivableId, bool $allowUnclassified, bool $lock = false): ?LedgerAccount
    {
        if ($seller->status !== 'active' || $clearingId === $receivableId) {
            return null;
        }
        $query = LedgerAccount::query()->ofEntity($orgId, $seller->id)->whereIn('id', [$clearingId, $receivableId])->orderBy('id');
        $accounts = ($lock ? $query->lockForUpdate() : $query)->get()->keyBy('id');
        $clearing = $accounts->get($clearingId);
        $receivable = $accounts->get($receivableId);
        if ($clearing === null || $receivable === null || ! self::asset($clearing) || ! self::asset($receivable)
            || $clearing->parent_id === null || $receivable->role !== 'receivable'
            || ! in_array($clearing->role, $allowUnclassified ? [null, self::ROLE] : [self::ROLE], true)
            || BankAccount::query()->ofEntity($orgId, $seller->id)->where('ledger_account_id', $clearingId)->exists()
            || LedgerAccount::query()->ofEntity($orgId, $seller->id)->where('parent_id', $clearingId)->exists()
            || LedgerAccount::query()->ofEntity($orgId, $seller->id)->where('role', self::ROLE)->whereKeyNot($clearingId)->exists()) {
            return null;
        }
        $pack = $this->packs->accounts($seller->packCode);
        if ($pack === [] || in_array($clearing->code, array_column($pack, 'code'), true)) {
            return null;
        }
        if ($clearing->role === null) {
            if (JournalLine::query()->where('organization_id', $orgId)->where('ledger_account_id', $clearingId)->exists()) {
                return null;
            }
        } elseif (! $this->priorClassification($orgId, $seller->id, $clearingId)) {
            // A role string alone is not the independently approved classification witness.
            return null;
        }

        return $clearing;
    }

    private function priorClassification(int $orgId, int $sellerId, int $clearingId): bool
    {
        $first = ProviderClearingPolicyVersion::query()->where('organization_id', $orgId)->where('legal_entity_id', $sellerId)
            ->where('clearing_account_id', $clearingId)->whereIn('status', ['approved', 'revoked'])->orderBy('id')->first();
        if ($first === null || $first->approval_id === null || $first->binding === null || ! hash_equals($first->binding, self::binding($first))) {
            return false;
        }
        $approval = $this->approvals->configurationState($orgId, $first->approval_id, $first->binding);

        return $approval !== null && $approval['status'] === 'approved' && $approval['decidedAt'] !== null
            && $approval['requesterId'] === $first->author_id && $approval['reviewerId'] === $first->reviewer_id;
    }

    private static function asset(LedgerAccount $account): bool
    {
        return $account->active && $account->postable && $account->category === 'asset' && $account->class === 4 && $account->normal_side === 'debit';
    }

    public static function binding(ProviderClearingPolicyVersion $version): string
    {
        return hash('sha256', json_encode([
            'provider_clearing_policy_v1', $version->id, $version->organization_id, $version->legal_entity_id,
            $version->provider, $version->merchant, $version->mode, $version->currency, $version->version,
            $version->clearing_account_id, $version->receivable_account_id, self::ROLE,
            $version->effective_from->toDateString(), $version->effective_to?->toDateString(), $version->author_id, $version->reviewer_id,
        ], JSON_THROW_ON_ERROR));
    }
}
