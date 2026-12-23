<?php

namespace Modules\Finance\Services;

use Illuminate\Support\Facades\DB;

/** Internal proof of an original posting, not proof of a supplier, due date or balance. */
final class SupplierPayablePostingEvidence
{
    /**
     * Read the credit, matching current role and disqualifying reversal in one
     * PostgreSQL statement. The effective date is the journal transaction date,
     * not the system's posted_at timestamp.
     *
     * @return array{lineId: int, entryId: int, effectiveOn: string, currency: string, originalAmount: string}|null
     */
    public function find(int $organizationId, int $entityId, string $currency, int $lineId, string $through): ?array
    {
        if ($organizationId < 1 || $entityId < 1 || $lineId < 1
            || preg_match('/^[A-Z]{3}$/D', $currency) !== 1
            || ! InvalidLedgerRange::validDate($through) || $through > now()->toDateString()
            || DB::getDriverName() !== 'pgsql') {
            return null;
        }

        $row = DB::selectOne(<<<'SQL'
            SELECT l.id AS line_id, j.id AS entry_id, j.transaction_date AS effective_on,
                   j.currency, l.credit::text AS original_amount
            FROM journal_lines l
            JOIN journal_entries j
              ON j.id = l.entry_id AND j.organization_id = l.organization_id
            JOIN legal_entities e
              ON e.id = j.legal_entity_id AND e.organization_id = j.organization_id
            JOIN ledger_accounts a
              ON a.id = l.ledger_account_id AND a.organization_id = j.organization_id
             AND a.legal_entity_id = j.legal_entity_id
            WHERE l.organization_id = ? AND j.legal_entity_id = ?
              AND e.currency = ? AND j.currency = e.currency
              AND l.id = ? AND j.status = 'posted' AND j.reversal_of_id IS NULL
              AND j.transaction_date <= ?
              AND a.role IN ('vendor', 'equipmentVendor')
              AND a.category = 'liability' AND a.normal_side = 'credit'
              AND a.postable = true AND a.active = true
              AND l.debit = 0 AND l.credit > 0
              AND NOT EXISTS (
                  SELECT 1 FROM journal_entries r
                  WHERE r.organization_id = j.organization_id
                    AND r.legal_entity_id = j.legal_entity_id
                    AND r.reversal_of_id = j.id AND r.status = 'posted'
                    AND r.transaction_date <= ?
              )
            SQL, [$organizationId, $entityId, $currency, $lineId, $through, $through]);

        if ($row === null || ! is_string($row->original_amount)
            || preg_match('/^[0-9]+\.[0-9]{4}$/D', $row->original_amount) !== 1) {
            return null;
        }

        return [
            'lineId' => (int) $row->line_id,
            'entryId' => (int) $row->entry_id,
            'effectiveOn' => (string) $row->effective_on,
            'currency' => (string) $row->currency,
            'originalAmount' => $row->original_amount,
        ];
    }
}
