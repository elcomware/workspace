<?php

namespace Modules\Finance\Services;

use Illuminate\Support\Facades\DB;
use stdClass;

/** Current issued obligations by recorded due date, not a forecast of cash receipts. */
final class ReceivablesDue
{
    private const int PAGE_SIZE = 25;

    /** @return array{exactAmounts: bool, rows: list<array{id: string, reference: string, due: string, currency: string, amount: string|null}>, hasNext: bool} */
    public function forEntity(int $organizationId, int $entityId, string $today, bool $overdue, int $page): array
    {
        $exact = DB::getDriverName() === 'pgsql';
        $query = DB::table('invoices')->where('organization_id', $organizationId)->where('legal_entity_id', $entityId)
            ->whereIn('status', ['issued', 'partial', 'partially_paid', 'overdue'])->where('issued_on', '<=', $today)
            ->where('due_on', $overdue ? '<' : '>=', $today)
            ->orderBy('due_on')->orderBy('id')->offset(($page - 1) * self::PAGE_SIZE)->limit(self::PAGE_SIZE + 1)
            ->select(['id', 'organization_id', 'legal_entity_id', 'account_id', 'entry_id', 'reference', 'currency', 'issued_on', 'due_on', 'status']);

        $rows = $exact ? DB::select(sprintf(self::SNAPSHOT, $query->toSql()), [...$query->getBindings(), $today]) : $query->get()->all();
        $selected = array_values(array_slice($rows, 0, self::PAGE_SIZE));

        return [
            'exactAmounts' => $exact,
            'rows' => array_map(static fn (stdClass $r): array => [
                'id' => (string) $r->id, 'reference' => (string) $r->reference, 'due' => (string) $r->due_on,
                'currency' => (string) $r->currency, 'amount' => isset($r->amount) ? Money::of((string) $r->amount) : null,
            ], $selected),
            'hasNext' => count($rows) > self::PAGE_SIZE,
        ];
    }

    // Candidate selection and all evidence share one PostgreSQL snapshot. The
    // cash ledger is never summed: only matched receivable lines verify amounts.
    private const string SNAPSHOT = <<<'SQL'
        WITH candidates AS (%s), cutoff AS (SELECT CAST(? AS date) AS today)
        SELECT i.id, i.reference, i.due_on, i.currency,
            CASE WHEN i.issued_on <= i.due_on AND i.currency ~ '^[A-Z]{3}$'
                AND s.issued_reference = i.reference AND s.issue_date = i.issued_on AND s.currency = i.currency
                AND s.net > 0 AND s.tax >= 0 AND s.gross = s.net + s.tax
                AND d.currency = s.currency AND d.issue_date = s.issue_date
                AND d.net = s.net AND d.tax = s.tax AND d.gross = s.gross
                AND ie.id IS NOT NULL
                AND NOT EXISTS (SELECT 1 FROM journal_entries r WHERE r.organization_id = ie.organization_id
                    AND r.legal_entity_id = ie.legal_entity_id AND r.status = 'posted' AND r.reversal_of_id = ie.id)
                AND NOT EXISTS (SELECT 1 FROM invoices x WHERE x.organization_id = i.organization_id
                    AND x.entry_id = i.entry_id AND x.id <> i.id)
                AND EXISTS (
                    SELECT 1 FROM journal_lines l JOIN ledger_accounts a ON a.organization_id = l.organization_id
                        AND a.legal_entity_id = i.legal_entity_id AND a.id = l.ledger_account_id AND a.role = 'receivable'
                    WHERE l.organization_id = i.organization_id AND l.entry_id = ie.id
                    GROUP BY l.entry_id HAVING SUM(l.debit) = s.gross AND SUM(l.credit) = 0
                )
                AND allocations.invalid = 0
                AND (i.status NOT IN ('partial', 'partially_paid') OR allocations.received > 0)
                AND s.gross > allocations.received
                THEN (s.gross - allocations.received)::text ELSE NULL END AS amount
        FROM candidates i CROSS JOIN cutoff
        LEFT JOIN issued_invoice_tax_snapshots s ON s.organization_id = i.organization_id
            AND s.legal_entity_id = i.legal_entity_id AND s.invoice_id = i.id
        LEFT JOIN draft_invoice_tax_applications d ON d.organization_id = s.organization_id
            AND d.legal_entity_id = s.legal_entity_id AND d.invoice_id = s.invoice_id AND d.id = s.application_id
        LEFT JOIN journal_entries ie ON ie.organization_id = i.organization_id
            AND ie.legal_entity_id = i.legal_entity_id AND ie.id = i.entry_id
            AND ie.status = 'posted' AND ie.reversal_of_id IS NULL AND ie.currency = i.currency AND ie.transaction_date = i.issued_on
        LEFT JOIN LATERAL (
            SELECT COALESCE(SUM(a.amount), 0) AS received, COUNT(*) FILTER (WHERE
                a.amount <= 0 OR p.id IS NULL OR p.amount <= 0 OR a.amount > p.amount
                OR p.paid_on < i.issued_on OR p.paid_on > cutoff.today OR pe.id IS NULL OR pe.id = ie.id
                OR EXISTS (SELECT 1 FROM journal_entries r WHERE r.organization_id = pe.organization_id
                    AND r.legal_entity_id = pe.legal_entity_id AND r.status = 'posted' AND r.reversal_of_id = pe.id)
                OR EXISTS (SELECT 1 FROM payments p2 WHERE p2.organization_id = p.organization_id
                    AND p2.entry_id = p.entry_id AND p2.id <> p.id)
                OR NOT EXISTS (
                    SELECT 1 FROM journal_lines l JOIN ledger_accounts la ON la.organization_id = l.organization_id
                        AND la.legal_entity_id = i.legal_entity_id AND la.id = l.ledger_account_id AND la.role = 'receivable'
                    WHERE l.organization_id = i.organization_id AND l.entry_id = pe.id
                    GROUP BY l.entry_id HAVING SUM(l.credit) = p.amount AND SUM(l.debit) = 0
                )
                OR EXISTS (
                    SELECT 1 FROM allocations a2 JOIN invoices i2 ON i2.organization_id = a2.organization_id AND i2.id = a2.invoice_id
                    WHERE a2.organization_id = p.organization_id AND a2.payment_id = p.id
                    GROUP BY a2.payment_id HAVING SUM(a2.amount) > p.amount OR BOOL_OR(a2.amount <= 0
                        OR i2.legal_entity_id <> i.legal_entity_id OR i2.account_id <> i.account_id OR i2.currency <> i.currency)
                )
            ) AS invalid
            FROM allocations a
            LEFT JOIN payments p ON p.organization_id = a.organization_id AND p.id = a.payment_id
                AND p.account_id = i.account_id AND p.currency = i.currency
            LEFT JOIN journal_entries pe ON pe.organization_id = p.organization_id AND pe.id = p.entry_id
                AND pe.legal_entity_id = i.legal_entity_id AND pe.status = 'posted' AND pe.reversal_of_id IS NULL
                AND pe.currency = i.currency AND pe.transaction_date = p.paid_on
            WHERE a.organization_id = i.organization_id AND a.invoice_id = i.id
        ) allocations ON TRUE
        ORDER BY i.due_on, i.id
        SQL;
}
