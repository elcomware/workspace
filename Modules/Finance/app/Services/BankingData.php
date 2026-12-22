<?php

namespace Modules\Finance\Services;

use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\LedgerAccount;

/** Bank accounts, mobile-money wallets and cash accounts of an entity with their balances. */
final class BankingData
{
    public function __construct(private readonly LedgerReports $reports) {}

    /** @return array{accounts: list<array<string, mixed>>, transactions: array<int, array<string, mixed>>, total: string, importAccounts: list<array{id: int, name: string, currency: string, maskedNumber: string}>} */
    public function forEntity(int $organizationId, int $entityId, string $asAt, ?string $importCurrency = null, ?string $expectedCurrency = null): array
    {
        $sums = $this->reports->sums($organizationId, $entityId, '1900-01-01', $asAt, $expectedCurrency);
        $balance = static function (int $id) use ($sums): string {
            $s = $sums[$id] ?? null;

            return $s === null ? '0.0000' : Money::sub(Money::add($s['open_debit'], $s['move_debit']), Money::add($s['open_credit'], $s['move_credit']));
        };

        $banks = DB::table('bank_accounts')->where('organization_id', $organizationId)->where('legal_entity_id', $entityId)->orderBy('name')->get();
        $ledger = LedgerAccount::query()->ofEntity($organizationId, $entityId)->where('category', 'asset')->where('class', 5)->where('postable', true)->orderBy('code')->get();

        $accounts = [];
        $total = '0.0000';
        foreach ($ledger as $account) {
            $net = $balance($account->id);
            $bank = $banks->firstWhere('ledger_account_id', $account->id);
            // Show accounts that hold money, are linked to a bank, or are a wallet or cash desk.
            if ($bank === null && Money::isZero($net)) {
                continue;
            }
            $total = Money::add($total, $net);
            $accounts[] = [
                'id' => $account->id,
                'code' => $account->code,
                'name' => $bank->name ?? ($account->display_name ?? $account->name),
                'ledgerName' => $account->display_name ?? $account->name,
                'kind' => $bank !== null ? 'bank' : (str_starts_with($account->code, '55') ? 'wallet' : (str_starts_with($account->code, '57') ? 'cash' : 'other')),
                'maskedNumber' => $bank->masked_number ?? null,
                'balance' => $net,
            ];
        }

        $transactions = DB::table('bank_transactions as t')
            ->join('bank_accounts as b', fn ($j) => $j->on('b.id', '=', 't.bank_id')->on('b.organization_id', '=', 't.organization_id'))
            ->where('t.organization_id', $organizationId)->where('b.legal_entity_id', $entityId)->where('t.booked_on', '<=', $asAt)
            ->orderByDesc('t.booked_on')->orderByDesc('t.id')->limit(200)
            ->get(['t.id', 't.booked_on', 't.reference', 't.amount', 't.entry_id', 'b.name as bank', 'b.currency', 'b.id as bank_id'])
            ->map(static fn (object $r): array => [
                'id' => (int) $r->id, 'date' => substr((string) $r->booked_on, 0, 10), 'reference' => $r->reference, 'bank' => $r->bank,
                'amount' => Money::of($r->amount), 'currency' => (string) $r->currency, 'bankId' => (int) $r->bank_id, 'entryId' => $r->entry_id !== null ? (int) $r->entry_id : null,
            ])->values()->all();

        $importAccounts = $importCurrency !== null && preg_match('/^[A-Z]{3}$/D', $importCurrency) === 1
            ? $banks->filter(static fn (object $bank): bool => $bank->currency === $importCurrency)
                ->map(static fn (object $bank): array => [
                    'id' => (int) $bank->id, 'name' => (string) $bank->name, 'currency' => (string) $bank->currency, 'maskedNumber' => (string) $bank->masked_number,
                ])->values()->all()
            : [];

        return ['accounts' => $accounts, 'transactions' => $transactions, 'total' => $total, 'importAccounts' => array_values($importAccounts)];
    }
}
