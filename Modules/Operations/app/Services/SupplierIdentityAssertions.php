<?php

namespace Modules\Operations\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Sales\ClientAccounts;
use App\Models\Membership;
use App\Models\Organization;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Modules\Operations\Models\SupplierIdentityAssertion;
use Modules\Operations\Models\SupplierIdentityDecision;

/**
 * Internal human identity assertions, not verified suppliers or payment authority.
 * Provisional author/reviewer permission split only; no public reader or consumer.
 *
 * @phpstan-type Details array{asserted_name:string,source_issuer_label:string,asserted_identity_ref:string,source_record_ref:string,source_version_ref:string,observed_on:string}
 */
final class SupplierIdentityAssertions
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly LegalEntities $entities,
        private readonly ClientAccounts $accounts,
    ) {}

    /** @param array<string, mixed>|null $details */
    public function propose(Organization $org, Membership $actor, int $entity, int $account, ?int $previousId, int $expectedRevision, string $kind, string $reason, ?array $details): int
    {
        $details = $this->validated($kind, $reason, $details);
        if ($expectedRevision < 0 || $expectedRevision >= 2147483647
            || ($previousId === null) !== ($expectedRevision === 0)
            || ($expectedRevision === 0) !== ($reason === 'initial')) {
            throw new DomainException('Identity assertion is unavailable.');
        }

        return DB::transaction(function () use ($org, $actor, $entity, $account, $previousId, $expectedRevision, $kind, $reason, $details): int {
            $this->requireReadCommitted();
            $this->access->lockGlobalPermission($org, $actor, 'operations.manage');
            $this->lockScope($org->id, $entity, $account);
            $head = $this->head($org->id, $entity, $account);
            if ($head?->id !== $previousId || ($head === null ? 0 : $head->revision) !== $expectedRevision) {
                throw new DomainException('Identity assertion head changed.');
            }
            $lastAuthor = null;
            if ($head !== null) {
                $outcome = $this->decision($org->id, $entity, $account, $head->id);
                if (! in_array($outcome, ['confirm', 'reject'], true) || ($outcome === 'confirm' && $head->kind === 'withdraw')) {
                    throw new DomainException('Identity assertion is unavailable.');
                }
                $lastAuthor = $outcome === 'confirm' ? $head->submitted_by_user_id : $head->last_confirmed_author_user_id;
                if ($outcome === 'confirm' && $details !== null && $this->sameDetails($head, $details)) {
                    throw new DomainException('Identity assertion has no changes.');
                }
            }
            $member = $this->access->lockGlobalPermission($org, $actor, 'operations.manage');
            $row = SupplierIdentityAssertion::create([
                'organization_id' => $org->id, 'legal_entity_id' => $entity, 'account_id' => $account,
                'revision' => $expectedRevision + 1, 'previous_assertion_id' => $previousId,
                'kind' => $kind, 'reason_code' => $reason,
                'submitted_by_member_id' => $member->id, 'submitted_by_user_id' => $member->user_id,
                'last_confirmed_author_user_id' => $lastAuthor, 'submitted_at' => now(),
            ] + ($details ?? []));
            $this->audit->record($org, $member, 'supplier_identity.proposed', 'supplier_identity_assertion', $row->id, ['legal_entity_id' => $entity]);

            return $row->id;
        });
    }

    public function review(Organization $org, Membership $actor, int $entity, int $account, int $assertionId, int $revision, string $outcome): int
    {
        if ($assertionId < 1 || $revision < 1 || ! in_array($outcome, ['confirm', 'reject'], true)) {
            throw new DomainException('Identity assertion is unavailable.');
        }

        return DB::transaction(function () use ($org, $actor, $entity, $account, $assertionId, $revision, $outcome): int {
            $this->requireReadCommitted();
            $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $this->lockScope($org->id, $entity, $account);
            $head = $this->head($org->id, $entity, $account);
            if ($head === null || $head->id !== $assertionId || $head->revision !== $revision) {
                throw new DomainException('Identity assertion head changed.');
            }
            if ($this->decision($org->id, $entity, $account, $assertionId) !== null) {
                throw new DomainException('Identity assertion is already reviewed.');
            }
            $member = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            // Approving cannot be done by either the requester or the last confirmed author.
            if ($member->user_id === $head->submitted_by_user_id
                || ($outcome === 'confirm' && $member->user_id === $head->last_confirmed_author_user_id)) {
                throw new AuthorizationException;
            }
            $decision = SupplierIdentityDecision::create([
                'organization_id' => $org->id, 'legal_entity_id' => $entity, 'account_id' => $account, 'assertion_id' => $assertionId,
                'reviewed_by_member_id' => $member->id, 'reviewed_by_user_id' => $member->user_id, 'outcome' => $outcome, 'reviewed_at' => now(),
            ]);
            $this->audit->record($org, $member, 'supplier_identity.'.$outcome, 'supplier_identity_assertion', $assertionId, ['legal_entity_id' => $entity]);

            return $decision->id;
        });
    }

    private function requireReadCommitted(): void
    {
        if (DB::getDriverName() !== 'pgsql' || DB::selectOne('SHOW transaction_isolation')?->transaction_isolation !== 'read committed') {
            throw new DomainException('Identity assertion is unavailable.');
        }
    }

    private function lockScope(int $org, int $entity, int $account): void
    {
        $locked = $entity > 0 ? $this->entities->lock($org, $entity) : null;
        if ($locked === null || $locked->status !== 'active' || $account < 1 || ! $this->accounts->exists($org, $account)) {
            throw new DomainException('Identity assertion is unavailable.');
        }
    }

    private function head(int $org, int $entity, int $account): ?SupplierIdentityAssertion
    {
        return SupplierIdentityAssertion::query()->where('organization_id', $org)->where('legal_entity_id', $entity)->where('account_id', $account)->orderByDesc('revision')->lockForUpdate()->first();
    }

    private function decision(int $org, int $entity, int $account, int $assertion): ?string
    {
        $value = SupplierIdentityDecision::query()->where('organization_id', $org)->where('legal_entity_id', $entity)->where('account_id', $account)->where('assertion_id', $assertion)->value('outcome');

        return is_string($value) ? $value : null;
    }

    /** @param Details $details */
    private function sameDetails(SupplierIdentityAssertion $row, array $details): bool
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
     * @return Details|null
     */
    private function validated(string $kind, string $reason, ?array $details): ?array
    {
        if ($kind === 'withdraw' && $reason === 'withdraw' && $details === null) {
            return null;
        }
        if ($kind !== 'identify' || ! in_array($reason, ['initial', 'identity_correction', 'source_correction', 'reattest'], true)
            || $details === null || count($details) !== 6
            || array_diff(array_keys($details), ['asserted_name', 'source_issuer_label', 'asserted_identity_ref', 'source_record_ref', 'source_version_ref', 'observed_on']) !== []
            || ! is_string($details['asserted_name'] ?? null) || ! mb_check_encoding($details['asserted_name'], 'UTF-8')
            || trim($details['asserted_name']) !== $details['asserted_name'] || $details['asserted_name'] === ''
            || mb_strlen($details['asserted_name']) > 180 || preg_match('/\p{C}/u', $details['asserted_name']) !== 0
            || ! is_string($details['source_issuer_label'] ?? null) || ! $this->opaque($details['source_issuer_label'])
            || ! is_string($details['asserted_identity_ref'] ?? null) || ! $this->opaque($details['asserted_identity_ref'])
            || ! is_string($details['source_record_ref'] ?? null) || ! $this->opaque($details['source_record_ref'])
            || ! is_string($details['source_version_ref'] ?? null) || ! $this->opaque($details['source_version_ref'])
            || ! is_string($details['observed_on'] ?? null) || ! $this->validDate($details['observed_on']) || $details['observed_on'] > now()->toDateString()) {
            throw new DomainException('Identity assertion details are invalid.');
        }

        return [
            'asserted_name' => $details['asserted_name'], 'source_issuer_label' => $details['source_issuer_label'],
            'asserted_identity_ref' => $details['asserted_identity_ref'], 'source_record_ref' => $details['source_record_ref'],
            'source_version_ref' => $details['source_version_ref'], 'observed_on' => $details['observed_on'],
        ];
    }

    private function opaque(string $value): bool
    {
        return preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/D', $value) === 1;
    }

    private function validDate(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) === 1
            && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4));
    }
}
