<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\SupplierPayableEvidenceDecision;
use Modules\Finance\Models\SupplierPayableEvidenceProposal;
use Modules\Finance\Services\SupplierPayableEvidenceSource;

/** The decision attests a human review of a recorded assertion, not settlement or authenticity. */
final class ReviewSupplierPayableEvidence
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly SupplierPayableEvidenceSource $source,
    ) {}

    public function handle(Organization $organization, Membership $actor, int $entityId, int $proposalId, string $outcome): int
    {
        if ($proposalId < 1 || ! in_array($outcome, ['confirm', 'reject'], true) || DB::getDriverName() !== 'pgsql') {
            throw new DomainException('Evidence is unavailable.');
        }

        return DB::transaction(function () use ($organization, $actor, $entityId, $proposalId, $outcome): int {
            $this->source->requireReadCommitted();
            $member = $this->access->lockGlobalPermission($organization, $actor, 'finance.manage');
            $candidate = SupplierPayableEvidenceProposal::query()->where('organization_id', $organization->id)
                ->where('legal_entity_id', $entityId)->whereKey($proposalId)->first();
            if ($candidate === null) {
                throw new DomainException('Evidence is unavailable.');
            }
            if ($outcome === 'confirm') {
                $this->source->lockOriginal($organization->id, $entityId, $candidate->journal_line_id);
            }
            $entity = $this->source->lockEntity($organization->id, $entityId);
            $proposal = SupplierPayableEvidenceProposal::query()->where('organization_id', $organization->id)
                ->where('legal_entity_id', $entity->id)->whereKey($proposalId)->lockForUpdate()->first();
            if ($proposal === null || $proposal->journal_line_id !== $candidate->journal_line_id) {
                throw new DomainException('Evidence is unavailable.');
            }
            if ($proposal->submitted_by_user_id === $member->user_id) {
                throw new AuthorizationException;
            }
            if (SupplierPayableEvidenceDecision::query()->where('organization_id', $organization->id)->where('proposal_id', $proposalId)->exists()) {
                throw new DomainException('Evidence is already reviewed.');
            }
            if ($outcome === 'confirm') {
                $facts = $this->source->capture($organization->id, $entity, $proposal->journal_line_id, $proposal->declared_account_id);
                if ($facts !== [
                    'lineId' => $proposal->journal_line_id, 'entryId' => $proposal->journal_entry_id,
                    'effectiveOn' => $proposal->effective_on, 'currency' => $proposal->currency,
                    'originalAmount' => $proposal->original_amount, 'fiscalStart' => $proposal->fiscal_starts_on, 'fiscalEnd' => $proposal->fiscal_ends_on,
                ]) {
                    throw new DomainException('Evidence is unavailable.');
                }
            }
            $member = $this->access->lockGlobalPermission($organization, $actor, 'finance.manage');
            $decision = SupplierPayableEvidenceDecision::create(['organization_id' => $organization->id, 'proposal_id' => $proposalId,
                'reviewed_by_member_id' => $member->id, 'reviewed_by_user_id' => $member->user_id, 'outcome' => $outcome, 'reviewed_at' => now()]);
            $this->audit->record($organization, $member, 'supplier_payable_evidence.'.$outcome, 'supplier_payable_evidence_proposal', $proposalId, ['legal_entity_id' => $entity->id]);

            return $decision->id;
        });
    }
}
