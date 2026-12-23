<?php

namespace Modules\Finance\Services;

use Illuminate\Support\Facades\DB;

/**
 * Posted opening-to-closing bridge for one entity and its current identified cash accounts.
 * This is not bank reconciliation, an account-completeness attestation or a statutory cash-flow statement.
 *
 * @phpstan-type Amounts array{inflow:string,outflow:string,net:string,entries:int}
 * @phpstan-type Reason 'requires_postgresql'|'invalid_bank_mapping'|'ambiguous_bank_mapping'|'bank_currency_mismatch'|'mixed_ledger_currency'|'no_identified_accounts'|'malformed_posted_entry'|'does_not_reconcile'
 * @phpstan-type Bridge array{state:'available',entityId:int,from:string,through:string,currency:string,accounts:int,opening:string,closing:string,period:Amounts,internal:Amounts,unclassified:Amounts,difference:string}|array{state:'unavailable',entityId:int,from:string,through:string,reason:Reason}
 */
final class PostedCashBridge
{
    /** @return Bridge */
    public function forEntity(int $organizationId, int $entityId, string $from, string $through): array
    {
        InvalidLedgerRange::check($entityId, null, $from, $through);
        if (DB::getDriverName() !== 'pgsql') {
            abort_unless(DB::table('legal_entities')->where('organization_id', $organizationId)->where('id', $entityId)->exists(), 404);

            return ['state' => 'unavailable', 'entityId' => $entityId, 'from' => $from, 'through' => $through, 'reason' => 'requires_postgresql'];
        }

        // Every aggregate, mapping and leg is resolved in one PostgreSQL statement snapshot.
        // No separately loaded balance or earlier chart is subtracted from a period movement.
        $row = DB::selectOne(self::SNAPSHOT, [$organizationId, $entityId, $from, $through]);
        abort_if($row === null, 404);
        $reason = match (true) {
            (int) $row->invalid_mapping > 0 => 'invalid_bank_mapping',
            (int) $row->duplicate_mapping > 0 => 'ambiguous_bank_mapping',
            (int) $row->wrong_bank_currency > 0 => 'bank_currency_mismatch',
            (int) $row->wrong_posted_currency > 0 => 'mixed_ledger_currency',
            (int) $row->accounts === 0 => 'no_identified_accounts',
            (int) $row->malformed_entries > 0 || (int) $row->cross_entity_legs > 0 => 'malformed_posted_entry',
            default => null,
        };
        if ($reason !== null) {
            return ['state' => 'unavailable', 'entityId' => $entityId, 'from' => $from, 'through' => $through, 'reason' => $reason];
        }

        $opening = Money::of((string) $row->opening);
        $closing = Money::of((string) $row->closing);
        $period = self::amounts((string) $row->period_debit, (string) $row->period_credit, (int) $row->period_entries);
        $internal = self::amounts((string) $row->internal_debit, (string) $row->internal_credit, (int) $row->internal_entries);
        $unclassified = self::amounts((string) $row->unclassified_debit, (string) $row->unclassified_credit, (int) $row->unclassified_entries);
        $ledgerMovement = Money::of((string) $row->period_net);
        $difference = Money::sub(Money::sub($closing, $opening), $ledgerMovement);
        // Opening/closing and period gross/net are calculated directly from cash legs.
        // Groups are independently aggregated from complete journals, not allocated a residual.
        if (! Money::isZero($difference)
            || Money::cmp($period['net'], $ledgerMovement) !== 0
            || ! Money::isZero($internal['net'])
            || Money::cmp(Money::add($internal['net'], $unclassified['net']), $ledgerMovement) !== 0
            || Money::cmp(Money::add($internal['inflow'], $unclassified['inflow']), $period['inflow']) !== 0
            || Money::cmp(Money::add($internal['outflow'], $unclassified['outflow']), $period['outflow']) !== 0
            || $period['entries'] !== $internal['entries'] + $unclassified['entries']) {
            return ['state' => 'unavailable', 'entityId' => $entityId, 'from' => $from, 'through' => $through, 'reason' => 'does_not_reconcile'];
        }

        return [
            'state' => 'available', 'entityId' => $entityId, 'from' => $from, 'through' => $through,
            'currency' => (string) $row->currency, 'accounts' => (int) $row->accounts,
            'opening' => $opening, 'closing' => $closing, 'period' => $period,
            'internal' => $internal, 'unclassified' => $unclassified, 'difference' => $difference,
        ];
    }

    /** @return Amounts */
    private static function amounts(string $debit, string $credit, int $entries): array
    {
        $inflow = Money::of($debit);
        $outflow = Money::of($credit);

        return ['inflow' => $inflow, 'outflow' => $outflow, 'net' => Money::sub($inflow, $outflow), 'entries' => $entries];
    }

    private const string SNAPSHOT = <<<'SQL'
        WITH entity AS (
            SELECT id, organization_id, currency
            FROM legal_entities WHERE organization_id = ? AND id = ?
        ), bounds AS (
            SELECT CAST(? AS date) AS first_day, CAST(? AS date) AS last_day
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
        ), cash_legs AS (
            SELECT e.id AS entry_id, e.organization_id, e.transaction_date, e.currency, l.debit, l.credit
            FROM entity t
            JOIN journal_entries e ON e.organization_id = t.organization_id AND e.legal_entity_id = t.id
            JOIN journal_lines l ON l.organization_id = e.organization_id AND l.entry_id = e.id
            JOIN eligible a ON a.organization_id = l.organization_id AND a.id = l.ledger_account_id
            CROSS JOIN bounds b
            WHERE e.status = 'posted' AND e.transaction_date <= b.last_day
        ), cross_entity_legs AS (
            SELECT COUNT(*) AS defects
            FROM entity t
            JOIN eligible a ON t.organization_id = a.organization_id
            JOIN journal_lines l ON l.organization_id = a.organization_id AND l.ledger_account_id = a.id
            JOIN journal_entries e ON e.organization_id = l.organization_id AND e.id = l.entry_id
            CROSS JOIN bounds b
            WHERE e.legal_entity_id <> t.id AND e.status = 'posted' AND e.transaction_date <= b.last_day
        ), cash_totals AS (
            SELECT COALESCE(SUM(l.debit - l.credit) FILTER (WHERE l.transaction_date < b.first_day), 0) AS opening,
                COALESCE(SUM(l.debit - l.credit), 0) AS closing,
                COALESCE(SUM(l.debit - l.credit) FILTER (WHERE l.transaction_date >= b.first_day), 0) AS period_net,
                COALESCE(SUM(l.debit) FILTER (WHERE l.transaction_date >= b.first_day), 0) AS period_debit,
                COALESCE(SUM(l.credit) FILTER (WHERE l.transaction_date >= b.first_day), 0) AS period_credit,
                COUNT(DISTINCT l.entry_id) FILTER (WHERE l.transaction_date >= b.first_day) AS period_entries
            FROM cash_legs l CROSS JOIN bounds b
        ), cash_entries AS (
            SELECT DISTINCT entry_id, organization_id, transaction_date, currency
            FROM cash_legs
        ), entry_totals AS (
            SELECT e.entry_id, e.transaction_date, e.currency,
                COUNT(*) AS line_count,
                COUNT(*) FILTER (WHERE a.id IS NOT NULL) AS cash_count,
                COUNT(DISTINCT a.id) AS cash_accounts,
                COUNT(*) FILTER (WHERE c.id IS NULL
                    OR (l.debit > 0 AND l.credit = 0 OR l.credit > 0 AND l.debit = 0) IS NOT TRUE
                    OR l.debit::text IN ('NaN', 'Infinity', '-Infinity')
                    OR l.credit::text IN ('NaN', 'Infinity', '-Infinity')) AS bad_lines,
                SUM(l.debit) AS total_debit, SUM(l.credit) AS total_credit,
                COALESCE(SUM(l.debit) FILTER (WHERE a.id IS NOT NULL), 0) AS cash_debit,
                COALESCE(SUM(l.credit) FILTER (WHERE a.id IS NOT NULL), 0) AS cash_credit
            FROM cash_entries e
            JOIN journal_lines l ON l.organization_id = e.organization_id AND l.entry_id = e.entry_id
            LEFT JOIN chart c ON c.organization_id = l.organization_id AND c.id = l.ledger_account_id
            LEFT JOIN eligible a ON a.organization_id = l.organization_id AND a.id = l.ledger_account_id
            GROUP BY e.entry_id, e.transaction_date, e.currency
        ), classified AS (
            SELECT e.*,
                (line_count = 2 AND cash_count = 2 AND cash_accounts = 2 AND bad_lines = 0
                    AND cash_debit = cash_credit AND cash_debit > 0) AS internal
            FROM entry_totals e
        ), categories AS (
            SELECT COALESCE(SUM(e.cash_debit) FILTER (WHERE e.internal), 0) AS internal_debit,
                COALESCE(SUM(e.cash_credit) FILTER (WHERE e.internal), 0) AS internal_credit,
                COUNT(*) FILTER (WHERE e.internal) AS internal_entries,
                COALESCE(SUM(e.cash_debit) FILTER (WHERE NOT e.internal), 0) AS unclassified_debit,
                COALESCE(SUM(e.cash_credit) FILTER (WHERE NOT e.internal), 0) AS unclassified_credit,
                COUNT(*) FILTER (WHERE NOT e.internal) AS unclassified_entries
            FROM classified e CROSS JOIN bounds b
            WHERE e.transaction_date >= b.first_day
        )
        SELECT t.currency,
            (SELECT COUNT(*) FROM mapping m LEFT JOIN chart a ON a.id = m.id
                WHERE a.id IS NULL OR NOT a.cash_shape OR (a.role IS NOT NULL AND a.role NOT IN ('cash', 'petty_cash'))) AS invalid_mapping,
            (SELECT COUNT(*) FROM mapping m WHERE m.links > 1) AS duplicate_mapping,
            (SELECT COUNT(*) FROM mapping m WHERE m.wrong_currency > 0) AS wrong_bank_currency,
            (SELECT COUNT(*) FROM entry_totals e WHERE e.currency <> t.currency) AS wrong_posted_currency,
            (SELECT COUNT(*) FROM entry_totals e WHERE e.bad_lines > 0 OR e.line_count < 2 OR e.total_debit <> e.total_credit) AS malformed_entries,
            (SELECT COUNT(*) FROM eligible) AS accounts,
            (SELECT defects FROM cross_entity_legs) AS cross_entity_legs,
            c.opening::text AS opening, c.closing::text AS closing, c.period_net::text AS period_net,
            c.period_debit::text AS period_debit, c.period_credit::text AS period_credit, c.period_entries,
            g.internal_debit::text AS internal_debit, g.internal_credit::text AS internal_credit, g.internal_entries,
            g.unclassified_debit::text AS unclassified_debit, g.unclassified_credit::text AS unclassified_credit, g.unclassified_entries
        FROM entity t CROSS JOIN cash_totals c CROSS JOIN categories g
        SQL;
}
