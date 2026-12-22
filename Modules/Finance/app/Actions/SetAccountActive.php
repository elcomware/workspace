<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\LedgerReports;
use Modules\Finance\Services\Money;
use Modules\Finance\Services\ReportCurrencyMismatch;

/** Deactivates an account that is not used, or activates it again. */
final class SetAccountActive
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly LedgerReports $reports,
    ) {}

    /**
     * Why each account cannot be deactivated (null when it can), for every account of the entity.
     *
     * @return array<int, string|null>
     */
    public function blockers(Organization $organization, int $entityId): array
    {
        $accounts = LedgerAccount::query()->ofEntity($organization->id, $entityId)->get(['id', 'parent_id', 'role', 'active']);
        $draftIds = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.entry_id')
            ->where('l.organization_id', $organization->id)->where('e.legal_entity_id', $entityId)->where('e.status', 'draft')
            ->distinct()->pluck('l.ledger_account_id')->map(fn ($id): int => (int) $id)->all();
        $sums = $this->reports->sums($organization->id, $entityId, '1900-01-01', '2999-12-31');
        $activeParents = $accounts->where('active', true)->pluck('parent_id')->filter()->flip();

        $result = [];
        foreach ($accounts as $account) {
            $s = $sums[$account->id] ?? null;
            $net = $s === null ? '0.0000' : Money::sub(Money::add($s['open_debit'], $s['move_debit']), Money::add($s['open_credit'], $s['move_credit']));
            $result[$account->id] = match (true) {
                $account->role !== null => 'The finance desk uses this account (for example for invoices and the cash flow), so it stays active.',
                $activeParents->has($account->id) => 'It still has active sub-accounts. Deactivate them first.',
                in_array($account->id, $draftIds, true) => 'A draft entry uses this account. Post or discard the draft first.',
                ! Money::isZero($net) => 'Its balance is not zero. Move the balance to another account first.',
                default => null,
            };
        }

        return $result;
    }

    public function handle(Organization $organization, Membership $actor, int $entityId, int $accountId, bool $active): LedgerAccount
    {
        $account = LedgerAccount::query()->ofEntity($organization->id, $entityId)->whereKey($accountId)->first();
        if (! $account instanceof LedgerAccount) {
            throw ValidationException::withMessages(['account' => 'The account was not found.']);
        }
        if (! $active) {
            try {
                $why = $this->blockers($organization, $entityId)[$account->id] ?? null;
            } catch (ReportCurrencyMismatch $issue) {
                throw ValidationException::withMessages(['account' => $issue->getMessage()]);
            }
            if ($why !== null) {
                throw ValidationException::withMessages(['account' => 'This account cannot be deactivated. '.$why]);
            }
        }
        $account->forceFill(['active' => $active])->save();
        $this->audit->record($organization, $actor, $active ? 'finance.account.activated' : 'finance.account.deactivated', 'ledger_account', $account->id, ['code' => $account->code]);

        return $account;
    }
}
