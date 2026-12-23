<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\SupplierPayableEvidenceProposal;
use Modules\Finance\Services\InvalidLedgerRange;
use Modules\Finance\Services\SupplierPayableEvidenceSource;

/** Internal evidence assertion; never exposes a posting or due balance. */
final class ProposeSupplierPayableEvidence
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly SupplierPayableEvidenceSource $source,
    ) {}

    public function handle(Organization $organization, Membership $actor, int $entityId, int $lineId, int $declaredAccountId, string $documentRef, string $locator, string $issuedOn, string $dueOn): int
    {
        // Opaque identifiers only: no URLs, paths, authorization material, or source content.
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/D', $documentRef) !== 1
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/D', $locator) !== 1
            || ! InvalidLedgerRange::validDate($issuedOn) || ! InvalidLedgerRange::validDate($dueOn)
            || $issuedOn > now()->toDateString() || $dueOn < $issuedOn) {
            throw new DomainException('Evidence details are invalid.');
        }

        return DB::transaction(function () use ($organization, $actor, $entityId, $lineId, $declaredAccountId, $documentRef, $locator, $issuedOn, $dueOn): int {
            $this->source->requireReadCommitted();
            $member = $this->access->lockGlobalPermission($organization, $actor, 'finance.manage');
            $this->source->lockOriginal($organization->id, $entityId, $lineId);
            $entity = $this->source->lockEntity($organization->id, $entityId);
            $facts = $this->source->capture($organization->id, $entity, $lineId, $declaredAccountId);
            if (SupplierPayableEvidenceProposal::query()->where('organization_id', $organization->id)->where('journal_line_id', $lineId)->exists()) {
                throw new DomainException('Evidence is already recorded.');
            }
            $member = $this->access->lockGlobalPermission($organization, $actor, 'finance.manage');
            $proposal = SupplierPayableEvidenceProposal::create([
                'organization_id' => $organization->id, 'legal_entity_id' => $entity->id,
                'journal_line_id' => $facts['lineId'], 'journal_entry_id' => $facts['entryId'], 'declared_account_id' => $declaredAccountId,
                'submitted_by_member_id' => $member->id, 'submitted_by_user_id' => $member->user_id,
                'currency' => $facts['currency'], 'effective_on' => $facts['effectiveOn'], 'original_amount' => $facts['originalAmount'],
                'fiscal_starts_on' => $facts['fiscalStart'], 'fiscal_ends_on' => $facts['fiscalEnd'],
                'source_document_ref' => $documentRef, 'source_locator' => $locator, 'source_issued_on' => $issuedOn, 'stated_due_on' => $dueOn,
                'submitted_at' => now(),
            ]);
            $this->audit->record($organization, $member, 'supplier_payable_evidence.proposed', 'supplier_payable_evidence_proposal', $proposal->id, ['legal_entity_id' => $entity->id]);

            return $proposal->id;
        });
    }
}
