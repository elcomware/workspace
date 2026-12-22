<?php

namespace App\Contracts\Calendar;

/** Tagged sources own their records. A calendar preview never edits them. */
interface AccountingYearEvidence
{
    public const string TAG = 'calendar.accounting_year_evidence';

    public function conflictsWithBaseline(int $organizationId, int $entityId, AccountingYearWindow $year): bool;

    public function hasRecordsFrom(int $organizationId, int $entityId, string $firstDate): bool;
}
