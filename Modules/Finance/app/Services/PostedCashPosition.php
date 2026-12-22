<?php

namespace Modules\Finance\Services;

use Illuminate\Support\Facades\DB;

/**
 * As-of posted cash balances, based on identified accounts in one entity's current
 * chart. This does not report bank availability, reconciliation or a forecast.
 *
 * @phpstan-type CashPosition array{state:'available',asAt:string,currency:string,positive:string,negative:string,accounts:int}|array{state:'unavailable',asAt:string,reason:'requires_postgresql'|'invalid_bank_mapping'|'ambiguous_bank_mapping'|'bank_currency_mismatch'|'mixed_ledger_currency'|'no_identified_accounts'}
 */
final class PostedCashPosition
{
    /** @return CashPosition */
    public function forEntity(int $organizationId, int $entityId, string $asAt): array
    {
        InvalidLedgerRange::check($entityId, null, $asAt, $asAt);
        if (DB::getDriverName() !== 'pgsql') {
            return ['state' => 'unavailable', 'asAt' => $asAt, 'reason' => 'requires_postgresql'];
        }

        // Currency, mappings and posted account balances share one PostgreSQL snapshot.
        $row = DB::selectOne(self::SNAPSHOT, [$organizationId, $entityId, $asAt]);
        abort_if($row === null, 404);

        $reason = match (true) {
            (int) $row->invalid_mapping > 0 => 'invalid_bank_mapping',
            (int) $row->duplicate_mapping > 0 => 'ambiguous_bank_mapping',
            (int) $row->wrong_bank_currency > 0 => 'bank_currency_mismatch',
            (int) $row->wrong_posted_currency > 0 => 'mixed_ledger_currency',
            (int) $row->accounts === 0 => 'no_identified_accounts',
            default => null,
        };
        if ($reason !== null) {
            return ['state' => 'unavailable', 'asAt' => $asAt, 'reason' => $reason];
        }

        return [
            'state' => 'available', 'asAt' => $asAt, 'currency' => (string) $row->currency,
            'positive' => Money::of((string) $row->positive), 'negative' => Money::of((string) $row->negative),
            'accounts' => (int) $row->accounts,
        ];
    }

    private const string SNAPSHOT = <<<'SQL'
        WITH entity AS (
            SELECT id, organization_id, currency
            FROM legal_entities WHERE organization_id = ? AND id = ?
        ), chart AS (
            SELECT a.id, a.organization_id, a.role,
                (a.postable AND a.category = 'asset' AND a.normal_side = 'debit') AS cash_shape
            FROM ledger_accounts a
            JOIN entity t ON t.id = a.legal_entity_id AND t.organization_id = a.organization_id
        ), mapping AS (
            SELECT b.ledger_account_id AS id, COUNT(*) AS links,
                COUNT(*) FILTER (WHERE b.currency <> t.currency) AS wrong_currency
            FROM bank_accounts b
            JOIN entity t ON t.id = b.legal_entity_id AND t.organization_id = b.organization_id
            GROUP BY b.ledger_account_id
        ), eligible AS (
            SELECT a.id, a.organization_id
            FROM chart a LEFT JOIN mapping m ON m.id = a.id
            WHERE a.cash_shape AND (a.role IN ('cash', 'petty_cash') OR (a.role IS NULL AND m.links = 1))
        ), posted AS (
            SELECT l.ledger_account_id AS id, SUM(l.debit - l.credit) AS balance,
                COUNT(*) FILTER (WHERE e.currency <> t.currency) AS wrong_currency
            FROM entity t
            JOIN journal_entries e ON e.organization_id = t.organization_id AND e.legal_entity_id = t.id
            JOIN journal_lines l ON l.organization_id = e.organization_id AND l.entry_id = e.id
            JOIN eligible a ON a.organization_id = l.organization_id AND a.id = l.ledger_account_id
            WHERE e.status = 'posted' AND e.transaction_date <= CAST(? AS date)
            GROUP BY l.ledger_account_id
        )
        SELECT t.currency,
            (SELECT COUNT(*) FROM mapping m LEFT JOIN chart a ON a.id = m.id
                WHERE a.id IS NULL OR NOT a.cash_shape OR (a.role IS NOT NULL AND a.role NOT IN ('cash', 'petty_cash'))) AS invalid_mapping,
            (SELECT COUNT(*) FROM mapping m WHERE m.links > 1) AS duplicate_mapping,
            (SELECT COUNT(*) FROM mapping m WHERE m.wrong_currency > 0) AS wrong_bank_currency,
            (SELECT COUNT(*) FROM posted p WHERE p.wrong_currency > 0) AS wrong_posted_currency,
            (SELECT COUNT(*) FROM eligible) AS accounts,
            (SELECT COALESCE(SUM(balance), 0)::text FROM posted WHERE balance > 0) AS positive,
            (SELECT COALESCE(SUM(balance), 0)::text FROM posted WHERE balance < 0) AS negative
        FROM entity t
        SQL;
}
