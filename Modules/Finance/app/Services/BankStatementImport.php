<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\BankTransaction;

/**
 * Manual statement register only. This never posts or links a journal entry.
 *
 * @phpstan-type ParsedRow array{row: int, booked_on: string, reference: string, amount: string, currency: string}
 * @phpstan-type ReviewRow array{row: int, booked_on: string, reference: string, amount: string, currency: string, status: 'new'|'duplicate'|'conflict'}
 * @phpstan-type Preview array{rows: list<ReviewRow>, counts: array{total: int, new: int, duplicates: int, conflicts: int}}
 * @phpstan-type ImportCounts array{total: int, inserted: int, duplicates: int, conflicts: int}
 */
final class BankStatementImport
{
    public const int MAX_BYTES = 1048576;

    public const int MAX_ROWS = 1000;

    public function __construct(
        private readonly AuditTrail $audit,
        private readonly AccessControl $access,
        private readonly LegalEntities $entities,
    ) {}

    /** @return list<ParsedRow> */
    public function parse(string $bytes, string $currency): array
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES || ! mb_check_encoding($bytes, 'UTF-8') || str_contains($bytes, "\0")) {
            throw ValidationException::withMessages(['file' => __('Upload a valid UTF-8 CSV file no larger than 1 MiB.')]);
        }
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        }
        $lines = preg_split('/\r\n|\n|\r/', $bytes);
        $header = $this->fields($lines[0] ?? '');
        if ($header !== ['booked_on', 'reference', 'amount', 'currency']) {
            throw ValidationException::withMessages(['file' => __('Use this CSV header: booked_on,reference,amount,currency.')]);
        }

        $rows = [];
        $today = now()->toDateString();
        foreach (array_slice($lines ?: [], 1, preserve_keys: true) as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw ValidationException::withMessages(['file' => __('A bank statement can contain at most 1,000 data rows.')]);
            }
            $cells = $this->fields($line);
            $row = $index + 1;
            if ($cells === null) {
                $this->invalidRow($row);
            }
            [$booked, $reference, $amount, $rowCurrency] = $cells;
            if (preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $booked, $date) !== 1
                || ! checkdate((int) $date[2], (int) $date[3], (int) $date[1])
                || $reference === '' || mb_strlen($reference) > 180 || preg_match('/\p{Cc}/u', $reference) === 1
                || preg_match('/\A[+-]?\d{1,16}(?:\.\d{1,4})?\z/', $amount) !== 1) {
                $this->invalidRow($row);
            }
            if ($booked > $today) {
                throw ValidationException::withMessages(['file' => __('CSV row :row has a future booking date.', ['row' => $row])]);
            }
            if ($rowCurrency !== $currency) {
                throw ValidationException::withMessages(['file' => __('CSV row :row must use the selected bank account currency.', ['row' => $row])]);
            }
            $rows[] = [
                'row' => $row, 'booked_on' => $booked, 'reference' => $reference,
                'amount' => Money::of(ltrim($amount, '+')), 'currency' => $rowCurrency,
            ];
        }
        if ($rows === []) {
            throw ValidationException::withMessages(['file' => __('The CSV must contain at least one bank statement row.')]);
        }

        return $rows;
    }

    /**
     * @param  list<ParsedRow>  $rows
     * @return Preview
     */
    public function classify(BankAccount $bank, array $rows): array
    {
        $existing = BankTransaction::query()->where('organization_id', $bank->organization_id)->where('bank_id', $bank->id)
            ->whereIn('reference', array_values(array_unique(array_column($rows, 'reference'))))
            ->get(['reference', 'booked_on', 'amount'])
            ->keyBy(static fn (BankTransaction $row): string => '#'.$row->reference);
        $file = [];
        $conflicting = [];
        foreach ($rows as $row) {
            $key = '#'.$row['reference'];
            $first = $file[$key] ?? null;
            if ($first !== null && ($first['booked_on'] !== $row['booked_on'] || $first['amount'] !== $row['amount'])) {
                $conflicting[$key] = true;
            }
            $file[$key] ??= $row;
        }

        $review = [];
        $counts = ['total' => count($rows), 'new' => 0, 'duplicates' => 0, 'conflicts' => 0];
        $seen = [];
        foreach ($rows as $row) {
            $key = '#'.$row['reference'];
            $stored = $existing->get($key);
            if (isset($conflicting[$key]) || ($stored !== null &&
                ($stored->booked_on->toDateString() !== $row['booked_on'] || $stored->amount !== $row['amount']))) {
                $status = 'conflict';
                $counts['conflicts']++;
            } elseif (isset($seen[$key]) || $stored !== null) {
                $status = 'duplicate';
                $counts['duplicates']++;
            } else {
                $status = 'new';
                $counts['new']++;
            }
            $seen[$key] = true;
            $review[] = $row + ['status' => $status];
        }

        return ['rows' => $review, 'counts' => $counts];
    }

    /**
     * @param  list<ParsedRow>  $rows
     * @return ImportCounts|null Null when any row conflicts under the bank lock.
     */
    public function commit(Organization $organization, Membership $actor, User $user, BankAccount $bank, array $rows): ?array
    {
        return DB::transaction(function () use ($organization, $actor, $user, $bank, $rows): ?array {
            $locked = BankAccount::query()->ofEntity($organization->id, $bank->legal_entity_id)->whereKey($bank->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->hasPermission($user, $organization, 'finance.manage'), 403);
            $entity = $this->entities->find($organization->id, $locked->legal_entity_id);
            if ($locked->currency !== $bank->currency || $entity?->currency !== $locked->currency) {
                throw ValidationException::withMessages(['receipt' => __('This bank statement preview is no longer valid. Preview the file again.')]);
            }
            $review = $this->classify($locked, $rows);
            if ($review['counts']['conflicts'] > 0) {
                return null;
            }

            $now = now();
            $inserts = [];
            foreach ($review['rows'] as $row) {
                if ($row['status'] !== 'new') {
                    continue;
                }
                $inserts[] = [
                    'organization_id' => $organization->id, 'bank_id' => $locked->id,
                    'booked_on' => $row['booked_on'], 'reference' => $row['reference'], 'amount' => $row['amount'],
                    'entry_id' => null, 'created_at' => $now, 'updated_at' => $now,
                ];
            }
            foreach (array_chunk($inserts, 200) as $chunk) {
                DB::table('bank_transactions')->insert($chunk);
            }

            $counts = ['total' => $review['counts']['total'], 'inserted' => count($inserts), 'duplicates' => $review['counts']['duplicates'], 'conflicts' => 0];
            $this->audit->record($organization, $actor, 'finance.bank_statement.imported', 'bank_account', $locked->id, [
                'inserted' => $counts['inserted'], 'duplicates' => $counts['duplicates'],
            ]);

            return $counts;
        });
    }

    /** @return array{string, string, string, string}|null */
    private function fields(string $line): ?array
    {
        // Normalized statements use one physical line per movement, RFC-style
        // quoted commas and doubled quotes, not embedded line breaks.
        if (strlen($line) > 2048 || preg_match('/\A(?:"(?:[^"]|"")*"|[^",]*)(?:,(?:"(?:[^"]|"")*"|[^",]*)){3}\z/', $line) !== 1) {
            return null;
        }
        $parts = str_getcsv($line, ',', '"', '');
        if (count($parts) !== 4 || in_array(null, $parts, true)) {
            return null;
        }

        return [trim($parts[0]), trim($parts[1]), trim($parts[2]), trim($parts[3])];
    }

    private function invalidRow(int $row): never
    {
        throw ValidationException::withMessages(['file' => __('CSV row :row must have a valid date, reference and signed decimal amount with at most four decimals.', ['row' => $row])]);
    }
}
