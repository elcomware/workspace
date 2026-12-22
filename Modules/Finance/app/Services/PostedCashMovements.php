<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\LegalEntities;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\LedgerAccount;

/**
 * Non-statutory management view of movements actually posted to identified cash accounts.
 * Neither class 5 nor a balance sheet bucket is evidence that an account holds cash.
 *
 * @phpstan-type Amounts array{inflow: string, outflow: string, net: string, entries: int}
 * @phpstan-type Account array{id: int, code: string, name: string, active: bool, inflow: string, outflow: string, net: string, entries: int}
 * @phpstan-type Line array{id: int, debit: string, credit: string}
 * @phpstan-type Movement array{entityId: int, currency: string, from: string, through: string, total: Amounts, breakdown: array{simple: Amounts, internal: Amounts, unresolved: Amounts}, accounts: list<Account>}
 */
final class PostedCashMovements
{
    public function __construct(private readonly LegalEntities $entities) {}

    /** @return Movement */
    public function forEntity(int $organizationId, int $entityId, string $from, string $through): array
    {
        InvalidLedgerRange::check($entityId, null, $from, $through);
        $entity = $this->entities->find($organizationId, $entityId);
        abort_if($entity === null, 404);
        $currency = $entity->currency;
        $ledger = LedgerAccount::query()->ofEntity($organizationId, $entityId)->orderBy('code')->get()->keyBy('id');
        $mapped = BankAccount::query()->ofEntity($organizationId, $entityId)
            ->where('currency', $currency)->pluck('ledger_account_id')->flip();
        $accounts = [];
        foreach ($ledger as $account) {
            if (! $account->postable || $account->category !== 'asset' || $account->normal_side !== 'debit') {
                continue;
            }
            if (! in_array($account->role, ['cash', 'petty_cash'], true) && ! ($account->role === null && $mapped->has($account->id))) {
                continue;
            }

            $accounts[$account->id] = [
                'id' => $account->id, 'code' => $account->code,
                'name' => $account->display_name ?? $account->name, 'active' => $account->active,
            ] + self::empty();
        }

        $total = self::empty();
        $breakdown = ['simple' => self::empty(), 'internal' => self::empty(), 'unresolved' => self::empty()];
        if ($accounts !== []) {
            $ids = array_keys($accounts);
            $query = DB::table('journal_entries as e')
                ->join('journal_lines as l', fn ($join) => $join->on('l.entry_id', '=', 'e.id')->on('l.organization_id', '=', 'e.organization_id'))
                ->where('e.organization_id', $organizationId)->where('e.legal_entity_id', $entityId)->where('e.status', 'posted')
                ->where('e.transaction_date', '>=', $from)->whereDate('e.transaction_date', '<=', $through)
                ->whereExists(fn (Builder $cash) => $cash->selectRaw('1')->from('journal_lines as c')
                    ->whereColumn('c.organization_id', 'e.organization_id')->whereColumn('c.entry_id', 'e.id')
                    ->whereIntegerInRaw('c.ledger_account_id', $ids))
                ->orderBy('e.transaction_date')->orderBy('e.id')->orderBy('l.id')
                ->select(['e.id as entry_id', 'e.currency', 'l.ledger_account_id', 'l.debit', 'l.credit']);

            $mismatches = [];
            $last = null;
            $lines = [];
            foreach ($query->cursor() as $row) {
                if ($row->currency !== $currency) {
                    $mismatches[(string) $row->currency] = true;

                    continue;
                }
                $entryId = (int) $row->entry_id;
                if ($last !== null && $last !== $entryId) {
                    $this->addEntry($lines, $ledger->all(), $accounts, $breakdown, $total);
                    $lines = [];
                }
                $last = $entryId;
                $lines[] = ['id' => (int) $row->ledger_account_id, 'debit' => Money::of($row->debit), 'credit' => Money::of($row->credit)];
            }
            if ($mismatches !== []) {
                $codes = array_map(strval(...), array_keys($mismatches));
                sort($codes);
                throw new ReportCurrencyMismatch($entityId, $currency, $codes, $from, $through);
            }
            if ($lines !== []) {
                $this->addEntry($lines, $ledger->all(), $accounts, $breakdown, $total);
            }
        }

        return [
            'entityId' => $entityId, 'currency' => $currency, 'from' => $from, 'through' => $through,
            'total' => $total, 'breakdown' => $breakdown, 'accounts' => array_values($accounts),
        ];
    }

    /**
     * @param  list<Line>  $lines
     * @param  array<int, LedgerAccount>  $ledger
     * @param  array<int, Account>  $accounts
     * @param  array{simple: Amounts, internal: Amounts, unresolved: Amounts}  $breakdown
     * @param  Amounts  $total
     */
    private function addEntry(array $lines, array $ledger, array &$accounts, array &$breakdown, array &$total): void
    {
        $cashIds = [];
        $inflow = $outflow = '0.0000';
        $other = null;
        foreach ($lines as $line) {
            $id = $line['id'];
            if (! isset($accounts[$id])) {
                $other = $ledger[$id] ?? null;

                continue;
            }
            $this->append($accounts[$id], $line['debit'], $line['credit'], ! isset($cashIds[$id]));
            $cashIds[$id] = true;
            $inflow = Money::add($inflow, $line['debit']);
            $outflow = Money::add($outflow, $line['credit']);
        }

        $kind = 'unresolved';
        // Only a simple, balanced pair is unambiguous. Mixed or split entries keep
        // their gross cash legs visible but do not imply particular receipts/payments.
        if (count($lines) === 2 && $this->opposite($lines[0], $lines[1])) {
            if (count($cashIds) === 2) {
                $kind = 'internal';
            } elseif (count($cashIds) === 1 && $other !== null && $other->postable
                && in_array($other->class, [1, 2, 3, 4, 6, 7, 8], true)
                && ! in_array($other->role, ['cash', 'petty_cash', 'transfer', 'shortLoan'], true)) {
                $kind = 'simple';
            }
        }
        $this->append($breakdown[$kind], $inflow, $outflow, true);
        $this->append($total, $inflow, $outflow, true);
    }

    /**
     * @param  Line  $first
     * @param  Line  $second
     */
    private function opposite(array $first, array $second): bool
    {
        return ($this->debitOnly($first) && $this->creditOnly($second) && Money::cmp($first['debit'], $second['credit']) === 0)
            || ($this->creditOnly($first) && $this->debitOnly($second) && Money::cmp($first['credit'], $second['debit']) === 0);
    }

    /** @param Line $line */
    private function debitOnly(array $line): bool
    {
        return Money::isPositive($line['debit']) && Money::isZero($line['credit']);
    }

    /** @param Line $line */
    private function creditOnly(array $line): bool
    {
        return Money::isPositive($line['credit']) && Money::isZero($line['debit']);
    }

    /** @return Amounts */
    private static function empty(): array
    {
        return ['inflow' => '0.0000', 'outflow' => '0.0000', 'net' => '0.0000', 'entries' => 0];
    }

    /** @param Amounts|Account $part */
    private function append(array &$part, string $inflow, string $outflow, bool $newEntry): void
    {
        $part['inflow'] = Money::add($part['inflow'], $inflow);
        $part['outflow'] = Money::add($part['outflow'], $outflow);
        $part['net'] = Money::sub($part['inflow'], $part['outflow']);
        $part['entries'] += $newEntry ? 1 : 0;
    }
}
