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

    /** Select existing detailed accounts only, without one evidence query per account. The write still rechecks under lock.
     * @return array{receivable: array{id:int, code:string, name:string}|null, clearingAccounts:list<array{id:int, code:string, name:string}>}
     */
    public function choices(int $orgId, LegalEntitySummary $seller, string $search = ''): array
    {
        $empty = ['receivable' => null, 'clearingAccounts' => []];
        if ($seller->status !== 'active') {
            return $empty;
        }
        $receivables = LedgerAccount::query()->ofEntity($orgId, $seller->id)->where('role', 'receivable')->limit(2)->get();
        $receivable = $receivables->first();
        if ($receivables->count() !== 1 || $receivable === null || ! self::asset($receivable)) {
            return $empty;
        }
        $pack = $this->packs->accounts($seller->packCode);
        $result = ['receivable' => self::option($receivable), 'clearingAccounts' => []];
        if ($pack === []) {
            return $result;
        }
        $assigned = LedgerAccount::query()->ofEntity($orgId, $seller->id)->where('role', self::ROLE)->limit(2)->get();
        if ($assigned->isNotEmpty()) {
            $account = $assigned->first();
            if ($assigned->count() === 1 && $this->clearing($orgId, $seller, $account->id, $receivable->id, true) !== null
                && ($search === '' || str_contains(mb_strtolower($account->code.' '.($account->display_name ?? $account->name)), mb_strtolower($search)))) {
                $result['clearingAccounts'][] = self::option($account);
            }

            return $result;
        }
        $accounts = LedgerAccount::query()->ofEntity($orgId, $seller->id)->whereKeyNot($receivable->id)->whereNull('role')
            ->where('active', true)->where('postable', true)->where('category', 'asset')->where('class', 4)->where('normal_side', 'debit')
            ->whereNotNull('parent_id')->whereNotIn('code', array_column($pack, 'code'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('bank_accounts as bank')->whereColumn('bank.organization_id', 'ledger_accounts.organization_id')->whereColumn('bank.legal_entity_id', 'ledger_accounts.legal_entity_id')->whereColumn('bank.ledger_account_id', 'ledger_accounts.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_accounts as child')->whereColumn('child.organization_id', 'ledger_accounts.organization_id')->whereColumn('child.legal_entity_id', 'ledger_accounts.legal_entity_id')->whereColumn('child.parent_id', 'ledger_accounts.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('journal_lines as line')->whereColumn('line.organization_id', 'ledger_accounts.organization_id')->whereColumn('line.ledger_account_id', 'ledger_accounts.id'))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('code', 'like', '%'.$search.'%')->orWhereRaw('LOWER(COALESCE(display_name, name)) LIKE ?', ['%'.mb_strtolower($search).'%'])))
            ->orderBy('code')->orderBy('id')->limit(40)->get();
        $result['clearingAccounts'] = array_values($accounts->map(self::option(...))->all());

        return $result;
    }

    /** @return array{id:int, code:string, name:string} */
    private static function option(LedgerAccount $account): array
    {
        return ['id' => $account->id, 'code' => $account->code, 'name' => $account->display_name ?? $account->name];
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
