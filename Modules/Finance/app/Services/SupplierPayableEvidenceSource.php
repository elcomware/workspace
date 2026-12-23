<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Calendar\AccountingYears;
use App\Contracts\Sales\ClientAccounts;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Resolves an original credit, never a payable balance or supplier identity. */
final class SupplierPayableEvidenceSource
{
    public function __construct(
        private readonly LegalEntities $entities,
        private readonly AccountingYears $years,
        private readonly ClientAccounts $accounts,
        private readonly SupplierPayablePostingEvidence $evidence,
    ) {}

    public function requireReadCommitted(): void
    {
        if (DB::getDriverName() !== 'pgsql'
            || DB::selectOne('SHOW transaction_isolation')?->transaction_isolation !== 'read committed') {
            throw new DomainException('Evidence is unavailable.');
        }
    }

    // Match reversal's original-entry then entity ordering. Only posted originals
    // qualify; draft posting is a separate entity-first workflow.
    public function lockOriginal(int $organizationId, int $entityId, int $lineId): void
    {
        if ($entityId < 1 || $lineId < 1) {
            throw new DomainException('Evidence is unavailable.');
        }
        $entry = DB::table('journal_entries as j')
            ->join('journal_lines as l', fn ($join) => $join->on('j.id', 'l.entry_id')->on('j.organization_id', 'l.organization_id'))
            ->where('j.organization_id', $organizationId)->where('j.legal_entity_id', $entityId)->where('l.id', $lineId)
            ->where('j.status', 'posted')->whereNull('j.reversal_of_id')
            ->lock('for share of j')->first(['j.id']);
        if ($entry === null || ! DB::table('journal_lines')->where('organization_id', $organizationId)
            ->where('entry_id', $entry->id)->where('id', $lineId)->sharedLock()->first(['id'])) {
            throw new DomainException('Evidence is unavailable.');
        }
    }

    public function lockEntity(int $organizationId, int $entityId): LegalEntitySummary
    {
        $entity = $entityId > 0 ? $this->entities->lock($organizationId, $entityId) : null;
        if ($entity === null || $entity->status !== 'active') {
            throw new DomainException('Evidence is unavailable.');
        }

        return $entity;
    }

    /** @return array{lineId:int,entryId:int,effectiveOn:string,currency:string,originalAmount:string,fiscalStart:string,fiscalEnd:string} */
    public function capture(int $organizationId, LegalEntitySummary $entity, int $lineId, int $declaredAccountId): array
    {
        if ($lineId < 1 || $declaredAccountId < 1 || DB::getDriverName() !== 'pgsql') {
            throw new DomainException('Evidence is unavailable.');
        }
        // Called after entry and entity locks; this fresh statement observes a reversal
        // committed by the previous entry-lock holder at READ COMMITTED.
        $source = $this->evidence->find($organizationId, $entity->id, $entity->currency, $lineId, now()->toDateString());
        if ($source === null || ! $this->accounts->exists($organizationId, $declaredAccountId)) {
            throw new DomainException('Evidence is unavailable.');
        }
        $year = $this->years->resolve($organizationId, $entity->id, $source['effectiveOn']);
        if ($year === null || ! $year->confirmed || $source['effectiveOn'] < $year->start || $source['effectiveOn'] > $year->end) {
            throw new DomainException('Evidence is unavailable.');
        }

        return $source + ['fiscalStart' => $year->start, 'fiscalEnd' => $year->end];
    }
}
