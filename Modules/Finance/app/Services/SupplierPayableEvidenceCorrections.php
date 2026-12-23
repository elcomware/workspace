<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntitySummary;
use App\Models\Membership;
use App\Models\Organization;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\SupplierPayableEvidenceCorrection;
use Modules\Finance\Models\SupplierPayableEvidenceCorrectionDecision;
use Modules\Finance\Models\SupplierPayableEvidenceDecision;
use Modules\Finance\Models\SupplierPayableEvidenceProposal;

/**
 * Internal recorded assertion history only; no public/current financial reader.
 *
 * @phpstan-type Assertion array{declared_account_id:int,source_document_ref:string,source_locator:string,source_issued_on:string,stated_due_on:string}
 */
final class SupplierPayableEvidenceCorrections
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly SupplierPayableEvidenceSource $source,
    ) {}

    /** @param array<string, mixed>|null $details */
    public function propose(Organization $org, Membership $actor, int $entityId, int $rootId, ?int $previousId, int $expectedRevision, string $kind, string $reason, ?array $details): int
    {
        $details = $this->validated($kind, $reason, $details);
        if ($expectedRevision < 0 || $expectedRevision >= 2147483647 || ($previousId === null) !== ($expectedRevision === 0)) {
            throw new DomainException('Evidence correction is unavailable.');
        }

        return DB::transaction(function () use ($org, $actor, $entityId, $rootId, $previousId, $expectedRevision, $kind, $reason, $details): int {
            $this->source->requireReadCommitted();
            $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $before = $this->root($org->id, $entityId, $rootId, false);
            if ($kind === 'replace') {
                $this->source->lockOriginal($org->id, $entityId, $before->journal_line_id);
            }
            $entity = $this->source->lockEntity($org->id, $entityId);
            $root = $this->root($org->id, $entityId, $rootId, true);
            if ($before->journal_line_id !== $root->journal_line_id) {
                throw new DomainException('Evidence correction is unavailable.');
            }
            $head = $this->head($org->id, $root->id);
            if ($head?->id !== $previousId || ($head === null ? 0 : $head->revision) !== $expectedRevision) {
                throw new DomainException('Evidence correction head changed.');
            }
            $outcome = $head === null
                ? SupplierPayableEvidenceDecision::query()->where('organization_id', $org->id)->where('proposal_id', $rootId)->value('outcome')
                : $this->decision($org->id, $rootId, $head->id);
            if (! in_array($outcome, ['confirm', 'reject'], true) || ($outcome === 'confirm' && $head?->kind === 'withdraw')) {
                throw new DomainException('Evidence correction is unavailable.');
            }
            // Carry the prior confirmed assertion author through rejections; no history scan.
            $lastAuthor = $outcome === 'confirm'
                ? ($head === null ? $root->submitted_by_user_id : $head->submitted_by_user_id)
                : $head?->last_confirmed_author_user_id;
            if ($details !== null) {
                $this->requireSameSource($org->id, $entity, $root, $details['declared_account_id']);
                // No-op only against the currently accepted effective assertion, never a rejected head.
                if ($outcome === 'confirm' && $this->sameAssertion($head ?? $root, $details)) {
                    throw new DomainException('Evidence correction has no changes.');
                }
            }
            $member = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $row = SupplierPayableEvidenceCorrection::create([
                'organization_id' => $org->id, 'root_proposal_id' => $rootId,
                'revision' => $expectedRevision + 1, 'previous_correction_id' => $previousId,
                'kind' => $kind, 'reason_code' => $reason,
                'submitted_by_member_id' => $member->id, 'submitted_by_user_id' => $member->user_id,
                'last_confirmed_author_user_id' => $lastAuthor, 'submitted_at' => now(),
            ] + ($details ?? []));
            $this->audit->record($org, $member, 'supplier_payable_evidence.correction_proposed', 'supplier_payable_evidence_correction', $row->id, ['root_proposal_id' => $rootId, 'legal_entity_id' => $entityId]);

            return $row->id;
        });
    }

    public function review(Organization $org, Membership $actor, int $entityId, int $rootId, int $correctionId, int $revision, string $outcome): int
    {
        if ($correctionId < 1 || $revision < 1 || ! in_array($outcome, ['confirm', 'reject'], true)) {
            throw new DomainException('Evidence correction is unavailable.');
        }

        return DB::transaction(function () use ($org, $actor, $entityId, $rootId, $correctionId, $revision, $outcome): int {
            $this->source->requireReadCommitted();
            $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $before = $this->root($org->id, $entityId, $rootId, false);
            $candidate = SupplierPayableEvidenceCorrection::query()->where('organization_id', $org->id)->where('root_proposal_id', $rootId)->whereKey($correctionId)->first();
            if ($candidate === null || $candidate->revision !== $revision) {
                throw new DomainException('Evidence correction is unavailable.');
            }
            if ($outcome === 'confirm' && $candidate->kind === 'replace') {
                $this->source->lockOriginal($org->id, $entityId, $before->journal_line_id);
            }
            $entity = $this->source->lockEntity($org->id, $entityId);
            $root = $this->root($org->id, $entityId, $rootId, true);
            $head = $this->head($org->id, $rootId);
            if ($before->journal_line_id !== $root->journal_line_id || $head === null || $head->id !== $correctionId || $head->revision !== $revision || $head->kind !== $candidate->kind) {
                throw new DomainException('Evidence correction head changed.');
            }
            if ($this->decision($org->id, $rootId, $correctionId) !== null) {
                throw new DomainException('Evidence correction is already reviewed.');
            }
            if ($outcome === 'confirm' && $head->kind === 'replace') {
                if ($head->declared_account_id === null) {
                    throw new DomainException('Evidence correction is unavailable.');
                }
                $this->requireSameSource($org->id, $entity, $root, $head->declared_account_id);
            }
            $member = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            // Conservatively require a third person to approve where the previous confirmed author differs from requester.
            if ($member->user_id === $head->submitted_by_user_id
                || ($outcome === 'confirm' && $member->user_id === $head->last_confirmed_author_user_id)) {
                throw new AuthorizationException;
            }
            $decision = SupplierPayableEvidenceCorrectionDecision::create([
                'organization_id' => $org->id, 'root_proposal_id' => $rootId, 'correction_id' => $correctionId,
                'reviewed_by_member_id' => $member->id, 'reviewed_by_user_id' => $member->user_id, 'outcome' => $outcome, 'reviewed_at' => now(),
            ]);
            $this->audit->record($org, $member, 'supplier_payable_evidence.correction_'.$outcome, 'supplier_payable_evidence_correction', $correctionId, ['root_proposal_id' => $rootId, 'legal_entity_id' => $entityId]);

            return $decision->id;
        });
    }

    private function root(int $org, int $entity, int $id, bool $lock): SupplierPayableEvidenceProposal
    {
        $query = SupplierPayableEvidenceProposal::query()->where('organization_id', $org)->where('legal_entity_id', $entity)->whereKey($id);
        $row = ($lock ? $query->lockForUpdate() : $query)->first();
        if ($row === null) {
            throw new DomainException('Evidence correction is unavailable.');
        }

        return $row;
    }

    private function head(int $org, int $root): ?SupplierPayableEvidenceCorrection
    {
        return SupplierPayableEvidenceCorrection::query()->where('organization_id', $org)->where('root_proposal_id', $root)->orderByDesc('revision')->lockForUpdate()->first();
    }

    private function decision(int $org, int $root, int $id): ?string
    {
        $outcome = SupplierPayableEvidenceCorrectionDecision::query()->where('organization_id', $org)->where('root_proposal_id', $root)->where('correction_id', $id)->value('outcome');

        return is_string($outcome) ? $outcome : null;
    }

    private function requireSameSource(int $org, LegalEntitySummary $entity, SupplierPayableEvidenceProposal $root, int $account): void
    {
        $facts = $this->source->capture($org, $entity, $root->journal_line_id, $account);
        if ($facts !== [
            'lineId' => $root->journal_line_id, 'entryId' => $root->journal_entry_id,
            'effectiveOn' => $root->effective_on, 'currency' => $root->currency,
            'originalAmount' => $root->original_amount, 'fiscalStart' => $root->fiscal_starts_on, 'fiscalEnd' => $root->fiscal_ends_on,
        ]) {
            throw new DomainException('Evidence correction is unavailable.');
        }
    }

    /** @param Assertion $details */
    private function sameAssertion(SupplierPayableEvidenceCorrection|SupplierPayableEvidenceProposal $row, array $details): bool
    {
        foreach ($details as $key => $value) {
            if ($row->getAttribute($key) !== $value) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>|null  $details
     * @return Assertion|null
     */
    private function validated(string $kind, string $reason, ?array $details): ?array
    {
        if ($kind === 'withdraw' && $reason === 'retract_assertion' && $details === null) {
            return null;
        }
        if ($kind !== 'replace' || ! in_array($reason, ['counterparty', 'source_reference', 'dates', 'multiple_fields', 'reattest'], true) || $details === null
            || array_diff(array_keys($details), ['declared_account_id', 'source_document_ref', 'source_locator', 'source_issued_on', 'stated_due_on']) !== []
            || count($details) !== 5
            || ! is_int($details['declared_account_id'] ?? null) || $details['declared_account_id'] < 1
            || ! is_string($details['source_document_ref'] ?? null) || ! is_string($details['source_locator'] ?? null)
            || ! is_string($details['source_issued_on'] ?? null) || ! is_string($details['stated_due_on'] ?? null)
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/D', $details['source_document_ref']) !== 1
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/D', $details['source_locator']) !== 1
            || ! InvalidLedgerRange::validDate($details['source_issued_on']) || ! InvalidLedgerRange::validDate($details['stated_due_on'])
            || $details['source_issued_on'] > now()->toDateString() || $details['stated_due_on'] < $details['source_issued_on']) {
            throw new DomainException('Evidence correction details are invalid.');
        }

        return [
            'declared_account_id' => $details['declared_account_id'],
            'source_document_ref' => $details['source_document_ref'],
            'source_locator' => $details['source_locator'],
            'source_issued_on' => $details['source_issued_on'],
            'stated_due_on' => $details['stated_due_on'],
        ];
    }
}
