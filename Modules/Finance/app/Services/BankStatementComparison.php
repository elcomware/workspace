<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\LegalEntities;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transient evidence review only. An equation that balances does not approve or reconcile a statement.
 *
 * @phpstan-type MatchTotals array{rows: int, movement: string}
 * @phpstan-type Book array{state: 'available', accountId: int, opening: string, closing: string, movement: string, openingGap: string, closingGap: string, movementGap: string, unmatchedLines: int}|array{state: 'unavailable', reason: 'bank_currency_mismatch'|'invalid_ledger_mapping'|'shared_ledger_mapping'|'mixed_ledger_currency'}
 * @phpstan-type Preview array{entityId: int, bank: array{id: int, name: string, currency: string}, from: string, through: string, statement: array{opening: string, closing: string, inflow: string, outflow: string, movement: string, computedClosing: string, difference: string, rows: int}, matches: array{matched: MatchTotals, unmatched: MatchTotals, legacy: MatchTotals, reversed: MatchTotals, review: MatchTotals}, ledger: Book, evidence?: array{fingerprint:?string,capturedAt:string}}
 */
final class BankStatementComparison
{
    public function __construct(private readonly AccessControl $access, private readonly LegalEntities $entities) {}

    /** @return 'available'|'requires_postgresql' */
    public function availability(): string
    {
        // SQLite's NUMERIC affinity may already have lost digits at storage time.
        return DB::getDriverName() === 'pgsql' ? 'available' : BankStatementComparisonUnavailable::REQUIRES_POSTGRESQL;
    }

    /** @return Preview */
    public function preview(Organization $organization, User $user, int $entityId, int $bankId, string $from, string $through, string $opening, string $closing, bool $captureEvidence = false): array
    {
        abort_unless($this->access->activeMembership($user, $organization) !== null
            && $this->access->hasPermission($user, $organization, 'finance.manage'), 403);
        $entity = $this->entities->find($organization->id, $entityId);
        abort_if($entity === null, 404);
        if ($this->availability() !== 'available') {
            throw new BankStatementComparisonUnavailable;
        }
        InvalidLedgerRange::check($entityId, null, $from, $through);
        if ($through > now()->toDateString()) {
            throw ValidationException::withMessages(['through' => __('The statement end date cannot be in the future.')]);
        }
        $opening = $this->balance($opening, 'opening');
        $closing = $this->balance($closing, 'closing');

        // PostgreSQL DATE bounds are inclusive; all totals come from one statement snapshot.
        $end = $through;
        $bindings = [$organization->id, $entityId, $bankId, $from, $end, $from, $from, $from, $end];
        $sql = self::SNAPSHOT;
        if ($captureEvidence) {
            $sql = str_replace('SELECT b.name, b.currency, b.ledger_account_id, b.valid_mapping, b.bank_mappings, k.*, s.*', self::EVIDENCE_SELECT, $sql);
            $sql = str_replace('FROM bank_scope AS b CROSS JOIN book_totals AS k LEFT JOIN statement_totals AS s ON 1 = 1', self::EVIDENCE_FROM, $sql);
            $bindings[] = $end;
        }
        $snapshot = DB::select($sql, $bindings);
        abort_if($snapshot === [], 404);
        $bank = $snapshot[0];
        abort_unless(preg_match('/\A[A-Z]{3}\z/', (string) $bank->currency) === 1, 422, __('The bank account has no valid currency.'));

        $matches = array_fill_keys(['matched', 'unmatched', 'legacy', 'reversed', 'review'], ['rows' => 0, 'movement' => '0.0000']);
        $inflow = $outflow = '0.0000';
        $rows = 0;
        foreach ($snapshot as $state) {
            if (! isset($matches[$state->match_state])) {
                continue;
            }
            $matches[$state->match_state] = ['rows' => (int) $state->row_count, 'movement' => Money::sub(Money::of($state->inflow), Money::of($state->outflow))];
            $inflow = Money::add($inflow, Money::of($state->inflow));
            $outflow = Money::add($outflow, Money::of($state->outflow));
            $rows += (int) $state->row_count;
        }
        $movement = Money::sub($inflow, $outflow);
        $computedClosing = Money::add($opening, $movement);

        $reason = match (true) {
            $bank->currency !== $entity->currency => 'bank_currency_mismatch',
            (int) $bank->valid_mapping !== 1 => 'invalid_ledger_mapping',
            (int) $bank->bank_mappings !== 1 => 'shared_ledger_mapping',
            (int) $bank->other_currency_count > 0 => 'mixed_ledger_currency',
            default => null,
        };
        if ($reason === null) {
            $bookOpening = Money::of($bank->book_opening);
            $bookMovement = Money::of($bank->book_movement);
            $bookClosing = Money::add($bookOpening, $bookMovement);
            $ledger = [
                'state' => 'available', 'accountId' => (int) $bank->ledger_account_id,
                'opening' => $bookOpening, 'closing' => $bookClosing, 'movement' => $bookMovement,
                'openingGap' => Money::sub($opening, $bookOpening), 'closingGap' => Money::sub($closing, $bookClosing),
                'movementGap' => Money::sub($movement, $bookMovement),
                'unmatchedLines' => (int) $bank->book_period_count - $matches['matched']['rows'],
            ];
        } else {
            $ledger = ['state' => 'unavailable', 'reason' => $reason];
        }

        $result = [
            'entityId' => $entityId, 'bank' => ['id' => $bankId, 'name' => (string) $bank->name, 'currency' => (string) $bank->currency],
            'from' => $from, 'through' => $through,
            'statement' => ['opening' => $opening, 'closing' => $closing, 'inflow' => $inflow, 'outflow' => $outflow, 'movement' => $movement,
                'computedClosing' => $computedClosing, 'difference' => Money::sub($closing, $computedClosing), 'rows' => $rows],
            'matches' => $matches, 'ledger' => $ledger,
        ];
        if ($captureEvidence) {
            $statementEvidence = (string) $bank->statement_evidence;
            $bookEvidence = (string) $bank->book_evidence;
            $result['evidence'] = [
                'fingerprint' => (int) $bank->statement_evidence_count > 10000 || (int) $bank->book_evidence_count > 10000
                    ? null
                    : hash('sha256', json_encode([$organization->id, $entityId, $bankId, $from, $through, $entity->currency, $bank->currency, $bank->ledger_account_id, $statementEvidence, $bookEvidence], JSON_THROW_ON_ERROR)),
                'capturedAt' => (string) $bank->captured_at,
            ];
        }

        return $result;
    }

    private function balance(string $input, string $name): string
    {
        if (preg_match('/\A[+-]?\d{1,16}(?:\.\d{1,4})?\z/', $input) !== 1) {
            throw ValidationException::withMessages([$name => __('Enter a signed balance with up to four decimals.')]);
        }

        return Money::of(ltrim($input, '+'));
    }

    private const string EVIDENCE_SELECT = <<<'SQL'
        SELECT b.name, b.currency, b.ledger_account_id, b.valid_mapping, b.bank_mappings, k.*, s.*,
            statement_timestamp()::text AS captured_at,
            se.payload AS statement_evidence, se.count AS statement_evidence_count,
            be.payload AS book_evidence, be.count AS book_evidence_count
        SQL;

    private const string EVIDENCE_FROM = <<<'SQL'
        FROM bank_scope AS b CROSS JOIN book_totals AS k LEFT JOIN statement_totals AS s ON 1 = 1
        CROSS JOIN LATERAL (
            SELECT COUNT(*) AS count, COALESCE(jsonb_agg(x.evidence ORDER BY x.id), '[]'::jsonb)::text AS payload
            FROM (
                SELECT transaction_id AS id, jsonb_build_array(transaction_id, booked_on::text, amount::text,
                    transaction_entry_id, match_id, matched_line_id, matched_at::text, matched_entry_id,
                    matched_reversal_of_id, matched_status, matched_currency, matched_account_id,
                    matched_debit::text, matched_credit::text, match_state) AS evidence
                FROM statement_states ORDER BY transaction_id LIMIT 10001
            ) x
        ) se
        CROSS JOIN LATERAL (
            SELECT COUNT(*) AS count, COALESCE(jsonb_agg(x.evidence ORDER BY x.id), '[]'::jsonb)::text AS payload
            FROM (
                SELECT l.id, jsonb_build_array(l.id, e.id, e.transaction_date::text,
                    e.currency, e.reversal_of_id, l.debit::text, l.credit::text) AS evidence
                FROM journal_lines AS l
                JOIN journal_entries AS e ON e.organization_id = l.organization_id AND e.id = l.entry_id
                WHERE l.organization_id = b.organization_id AND l.ledger_account_id = b.ledger_account_id
                    AND e.legal_entity_id = b.legal_entity_id AND e.status = 'posted' AND e.transaction_date <= ?
                ORDER BY l.id LIMIT 10001
            ) x
        ) be
        SQL;

    private const string SNAPSHOT = <<<'SQL'
        WITH bank_scope AS (
            SELECT b.*, CASE WHEN a.id IS NOT NULL AND a.category = 'asset' AND a.normal_side = 'debit'
                        AND a.postable THEN 1 ELSE 0 END AS valid_mapping,
                (SELECT COUNT(*) FROM bank_accounts AS another
                   WHERE another.organization_id = b.organization_id
                   AND another.ledger_account_id = b.ledger_account_id) AS bank_mappings
            FROM bank_accounts AS b
            LEFT JOIN ledger_accounts AS a ON a.id = b.ledger_account_id
                 AND a.organization_id = b.organization_id AND a.legal_entity_id = b.legal_entity_id
            WHERE b.organization_id = ? AND b.legal_entity_id = ? AND b.id = ?
        ), statement_states AS (
            SELECT t.amount, t.id AS transaction_id, t.booked_on, t.entry_id AS transaction_entry_id,
                m.id AS match_id, m.journal_line_id AS matched_line_id, m.matched_at,
                e.id AS matched_entry_id, e.reversal_of_id AS matched_reversal_of_id,
                e.status AS matched_status, e.currency AS matched_currency,
                l.ledger_account_id AS matched_account_id, l.debit AS matched_debit, l.credit AS matched_credit,
            CASE
                WHEN m.id IS NULL THEN CASE WHEN t.entry_id IS NULL THEN 'unmatched' ELSE 'legacy' END
                WHEN t.entry_id IS NULL OR e.id IS NULL OR t.entry_id <> e.id OR e.reversal_of_id IS NOT NULL
                     OR e.status <> 'posted' OR e.currency <> b.currency OR l.ledger_account_id <> b.ledger_account_id
                     OR substr(CAST(e.transaction_date AS TEXT),1,10) <> substr(CAST(t.booked_on AS TEXT),1,10)
                     OR NOT ((t.amount > 0 AND l.debit = t.amount AND l.credit = 0)
                          OR (t.amount < 0 AND l.credit = -t.amount AND l.debit = 0))
                    THEN 'review'
                WHEN EXISTS (
                    SELECT 1 FROM journal_entries AS r
                    WHERE r.organization_id = e.organization_id AND r.legal_entity_id = e.legal_entity_id
                      AND r.reversal_of_id = e.id AND r.status = 'posted'
                ) THEN 'reversed'
                ELSE 'matched'
            END AS match_state
            FROM bank_scope AS b
            JOIN bank_transactions AS t ON t.organization_id = b.organization_id AND t.bank_id = b.id
            LEFT JOIN bank_transaction_matches AS m ON m.organization_id = t.organization_id AND m.bank_transaction_id = t.id
            LEFT JOIN journal_lines AS l ON l.organization_id = t.organization_id AND l.id = m.journal_line_id
            LEFT JOIN journal_entries AS e ON e.organization_id = t.organization_id AND e.id = l.entry_id
                 AND e.legal_entity_id = b.legal_entity_id
            WHERE t.booked_on >= ? AND t.booked_on <= ?
        ), statement_totals AS (
            SELECT match_state, COUNT(*) AS row_count,
                   SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) AS inflow,
                   SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END) AS outflow
            FROM statement_states
            GROUP BY match_state
        ), book_totals AS (
            SELECT COALESCE(SUM(CASE WHEN e.transaction_date < ? THEN l.debit - l.credit ELSE 0 END), 0) AS book_opening,
                   COALESCE(SUM(CASE WHEN e.transaction_date >= ? THEN l.debit - l.credit ELSE 0 END), 0) AS book_movement,
                   COALESCE(SUM(CASE WHEN e.transaction_date >= ? THEN 1 ELSE 0 END), 0) AS book_period_count,
                   COALESCE(SUM(CASE WHEN e.currency <> b.currency THEN 1 ELSE 0 END), 0) AS other_currency_count
            FROM bank_scope AS b
            JOIN journal_lines AS l ON l.organization_id = b.organization_id AND l.ledger_account_id = b.ledger_account_id
            JOIN journal_entries AS e ON e.organization_id = l.organization_id AND e.id = l.entry_id
                 AND e.legal_entity_id = b.legal_entity_id
            WHERE e.status = 'posted' AND e.transaction_date <= ?
        )
        SELECT b.name, b.currency, b.ledger_account_id, b.valid_mapping, b.bank_mappings, k.*, s.*
        FROM bank_scope AS b CROSS JOIN book_totals AS k LEFT JOIN statement_totals AS s ON 1 = 1
        SQL;
}
