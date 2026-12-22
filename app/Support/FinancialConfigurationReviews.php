<?php

namespace App\Support;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\Approvals;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\ConfigurationApproval;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** @phpstan-type Assessment array{assessment_date:string, source_revision:string, basis:string, rounding_mode:string, rounding_scale:int|null} */
final class FinancialConfigurationReviews
{
    public function __construct(
        private readonly LegalEntities $entities,
        private readonly AccessControl $access,
        private readonly Approvals $approvals,
        private readonly AuditTrail $audit,
    ) {}

    /** @param callable(int,int,int):?FinancialConfigurationVersion $load
     * @return array<string,mixed>
     */
    public function view(Organization $org, Membership $actor, FinancialConfigurationKind $kind, int $entityId, int $versionId, callable $load): array
    {
        $entity = $this->entities->find($org->id, $entityId);
        $version = $load($org->id, $entityId, $versionId);
        abort_if($entity === null || $version === null, 404);

        return $this->viewVersion($org, $actor, $kind, $entity, $versionId, $version);
    }

    /**
     * @param  Assessment  $assessment
     * @param  callable(int,int,int):?FinancialConfigurationVersion  $load
     * @return array<string,mixed>
     */
    public function request(Organization $org, Membership $actor, FinancialConfigurationKind $kind, int $entityId, int $versionId, int $reviewerId, array $assessment, callable $load): array
    {
        return DB::transaction(function () use ($org, $actor, $kind, $entityId, $versionId, $reviewerId, $assessment, $load): array {
            $entity = $this->entities->lock($org->id, $entityId);
            abort_if($entity === null, 404);
            $requester = $this->manager($org, $actor, $kind->permission());
            self::requireActivePayrollEntity($kind, $entity);
            $version = $load($org->id, $entityId, $versionId);
            abort_if($version === null, 404);
            $this->validateVersion($version, $kind, $entity, $assessment);
            $query = $this->reviews($kind, $org->id, $entityId, $versionId);
            if ($query->exists()) {
                throw ValidationException::withMessages(['review' => __('This exact version already has a review request. Add a new version to request another review.')]);
            }

            $author = Membership::query()->where('organization_id', $org->id)->whereKey($version->authorId)->firstOrFail(['id', 'user_id']);
            $snapshot = $this->snapshot($kind, $entity, $version, $versionId, $assessment);
            $fingerprint = self::fingerprint($snapshot);
            $approvalId = $this->approvals->openConfiguration($org, $requester, $reviewerId, new ConfigurationApproval($fingerprint, $author->user_id));
            $id = $query->insertGetId([
                'organization_id' => $org->id, 'legal_entity_id' => $entityId, 'version_id' => $versionId,
                'approval_id' => $approvalId, 'reviewer_id' => $reviewerId, 'fingerprint' => $fingerprint,
                'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'requested_at' => now(),
            ]);
            $this->audit->record($org, $requester, 'financial_configuration.review_requested', 'financial_configuration_review', $id, [
                'kind' => $kind->value, 'entity_id' => $entityId, 'version_id' => $versionId, 'approval_id' => $approvalId,
            ]);

            return $this->viewVersion($org, $requester, $kind, $entity, $versionId, $version);
        });
    }

    /** @param callable(int,int,int):?FinancialConfigurationVersion $load
     * @return array<string,mixed>
     */
    public function decide(Organization $org, Membership $actor, FinancialConfigurationKind $kind, int $entityId, int $versionId, string $fingerprint, string $decision, callable $load): array
    {
        return DB::transaction(function () use ($org, $actor, $kind, $entityId, $versionId, $fingerprint, $decision, $load): array {
            $entity = $this->entities->lock($org->id, $entityId);
            abort_if($entity === null, 404);
            $version = $load($org->id, $entityId, $versionId);
            $review = $this->reviews($kind, $org->id, $entityId, $versionId)->lockForUpdate()->first();
            abort_if($version === null || $review === null || (int) $review->reviewer_id !== $actor->id, 404);
            $snapshot = self::storedSnapshot((string) $review->snapshot);
            if (! hash_equals((string) $review->fingerprint, $fingerprint)
                || ! $this->matches($kind, $entity, $version, $versionId, $snapshot, $fingerprint)) {
                throw ValidationException::withMessages(['review' => __('The reviewed configuration or source has changed. Reopen the exact version.')]);
            }

            self::requireActivePayrollEntity($kind, $entity);

            // Access takes its parent/step locks, re-reads verified active
            // membership and checks the protected purpose and required scope.
            $this->approvals->decideConfiguration($org, $actor, (int) $review->approval_id, $fingerprint, $decision);

            return $this->viewVersion($org, $actor, $kind, $entity, $versionId, $version);
        });
    }

    /**
     * Internal authority only. Call while holding the selected legal entity lock.
     *
     * @return array{approvalId:int,fingerprint:string,authorUserId:int,requesterUserId:int,assessment:Assessment}|null
     */
    public function approvedAuthority(Organization $org, FinancialConfigurationKind $kind, LegalEntitySummary $entity, int $versionId, FinancialConfigurationVersion $version): ?array
    {
        $record = $this->reviews($kind, $org->id, $entity->id, $versionId)->first();
        if ($record === null) {
            return null;
        }
        $approvalId = (int) $record->approval_id;
        $fingerprint = (string) $record->fingerprint;
        $snapshot = self::storedSnapshot((string) $record->snapshot);
        $approval = $this->approvals->configurationState($org->id, $approvalId, $fingerprint);
        if ($approval === null || $approval['status'] !== 'approved' || $approval['decidedAt'] === null
            || $approval['reviewerId'] !== (int) $record->reviewer_id
            || ! $this->matches($kind, $entity, $version, $versionId, $snapshot, $fingerprint)) {
            return null;
        }

        $members = Membership::query()->where('organization_id', $org->id)
            ->whereIn('id', [$version->authorId, $approval['requesterId'], $approval['reviewerId']])->get(['id', 'user_id'])->keyBy('id');
        $author = $members->get($version->authorId)?->user_id;
        $requester = $members->get($approval['requesterId'])?->user_id;
        $reviewer = $members->get($approval['reviewerId'])?->user_id;
        if ($author === null || $requester === null || $reviewer === null
            || $author !== $approval['authorUserId'] || $reviewer === $author || $reviewer === $requester) {
            return null;
        }

        /** @var Assessment $assessment */
        $assessment = $snapshot['assessment'];

        return [
            'approvalId' => $approvalId, 'fingerprint' => $fingerprint,
            'authorUserId' => $author, 'requesterUserId' => $requester, 'assessment' => $assessment,
        ];
    }

    /** @return array<string,mixed> */
    private function viewVersion(Organization $org, Membership $actor, FinancialConfigurationKind $kind, LegalEntitySummary $entity, int $versionId, FinancialConfigurationVersion $version): array
    {
        $record = $this->reviews($kind, $org->id, $entity->id, $versionId)->first();
        $review = null;
        if ($record !== null) {
            $approvalId = (int) $record->approval_id;
            $fingerprint = (string) $record->fingerprint;
            $snapshot = self::storedSnapshot((string) $record->snapshot);
            $approval = $this->approvals->configurationState($org->id, $approvalId, $fingerprint);
            $decision = $approval['status'] ?? 'unavailable';
            $matches = $this->matches($kind, $entity, $version, $versionId, $snapshot, $fingerprint);
            $member = $actor->id === (int) $record->reviewer_id ? Membership::query()->where('organization_id', $org->id)->whereKey($actor->id)->first() : null;
            $user = $member === null ? null : User::query()->find($member->user_id);
            unset($snapshot['version']['author']);
            if ($kind === FinancialConfigurationKind::PayrollEmployer) {
                unset($snapshot['version']['parameters']['termCommitment']);
            }
            $review = [
                'state' => $matches ? $decision : 'stale',
                'decision' => $decision,
                'decidedAt' => $approval['decidedAt'] ?? null,
                'fingerprint' => $fingerprint,
                'snapshot' => $snapshot,
                'canDecide' => $matches && $decision === 'pending' && ($kind === FinancialConfigurationKind::Tax || $entity->status === 'active') && $user !== null && $this->access->hasPermission($user, $org, 'access.manage'),
            ];
        }

        $canRequest = $record === null && $version->provenance === 'unverified'
            && ($kind === FinancialConfigurationKind::Tax || $entity->status === 'active');
        $author = $canRequest
            ? Membership::query()->where('organization_id', $org->id)->whereKey($version->authorId)->first(['user_id'])
            : null;
        $eligible = $author === null ? [] : $this->approvals->configurationReviewers($org->id, $actor->user_id, $author->user_id);

        return [
            'entityId' => $entity->id, 'versionId' => $versionId, 'review' => $review,
            'canRequest' => $canRequest,
            'eligibleReviewers' => $eligible,
            'productionEstimateEnabled' => false,
        ];
    }

    /** @param Assessment $assessment
     * @return array<string,mixed>
     */
    private function snapshot(FinancialConfigurationKind $kind, LegalEntitySummary $entity, FinancialConfigurationVersion $version, int $versionId, array $assessment): array
    {
        return [
            'kind' => $kind->value,
            'entity' => ['id' => $entity->id, 'country' => $entity->country, 'currency' => $entity->currency, 'packCode' => $entity->packCode],
            'version' => ['id' => $versionId, 'author' => $version->authorId, 'provenance' => $version->provenance,
                'sourceReference' => $version->sourceReference, 'effectiveFrom' => $version->effectiveFrom,
                'effectiveTo' => $version->effectiveTo, 'parameters' => $version->parameters],
            'assessment' => $assessment,
        ];
    }

    /** @param array<string,mixed> $snapshot */
    private function matches(FinancialConfigurationKind $kind, LegalEntitySummary $entity, FinancialConfigurationVersion $version, int $versionId, array $snapshot, string $fingerprint): bool
    {
        $assessment = $snapshot['assessment'] ?? null;
        if (! is_array($assessment) || ! isset($assessment['assessment_date'], $assessment['source_revision'], $assessment['basis'], $assessment['rounding_mode'])
            || ! is_string($assessment['assessment_date']) || ! is_string($assessment['source_revision']) || ! is_string($assessment['basis'])
            || ! is_string($assessment['rounding_mode']) || ! is_int($assessment['rounding_scale'] ?? null) && ($assessment['rounding_scale'] ?? null) !== null) {
            return false;
        }

        return $version->provenance === 'unverified'
            && hash_equals($fingerprint, self::fingerprint($snapshot))
            && hash_equals($fingerprint, self::fingerprint($this->snapshot($kind, $entity, $version, $versionId, [
                'assessment_date' => $assessment['assessment_date'], 'source_revision' => $assessment['source_revision'],
                'basis' => $assessment['basis'], 'rounding_mode' => $assessment['rounding_mode'],
                'rounding_scale' => $assessment['rounding_scale'] ?? null,
            ])));
    }

    /** @param Assessment $assessment */
    private function validateVersion(FinancialConfigurationVersion $version, FinancialConfigurationKind $kind, LegalEntitySummary $entity, array $assessment): void
    {
        if ($version->provenance !== 'unverified') {
            throw ValidationException::withMessages(['review' => __('Synthetic settings cannot be submitted for configuration review.')]);
        }
        if ($kind !== FinancialConfigurationKind::Tax && ($version->parameters['currency'] ?? null) !== $entity->currency) {
            throw ValidationException::withMessages(['review' => __('The configuration currency does not match the selected legal entity.')]);
        }
        if ($assessment['assessment_date'] < $version->effectiveFrom || ($version->effectiveTo !== null && $assessment['assessment_date'] > $version->effectiveTo)) {
            throw ValidationException::withMessages(['assessment_date' => __('The assessment date must be within the version’s effective dates.')]);
        }
        $requiredBasis = match ($kind) {
            FinancialConfigurationKind::Tax => 'exclusive_net',
            FinancialConfigurationKind::Payroll => ($version->parameters['method'] ?? '') === 'fixed' ? 'fixed_amount' : 'contractual_base',
            FinancialConfigurationKind::PayrollEmployer => 'employment_relationship',
        };
        if ($kind === FinancialConfigurationKind::PayrollEmployer && $assessment['rounding_mode'] !== 'none') {
            throw ValidationException::withMessages(['rounding_mode' => __('Employer review does not use a rounding rule.')]);
        }
        if ($assessment['basis'] !== $requiredBasis) {
            throw ValidationException::withMessages(['basis' => __('Choose the assessment basis that matches this version.')]);
        }
        if (($assessment['rounding_mode'] === 'none') !== ($assessment['rounding_scale'] === null)) {
            throw ValidationException::withMessages(['rounding_scale' => __('Choose a scale only when recording a rounding method.')]);
        }
    }

    private static function requireActivePayrollEntity(FinancialConfigurationKind $kind, LegalEntitySummary $entity): void
    {
        if ($kind !== FinancialConfigurationKind::Tax && $entity->status !== 'active') {
            throw ValidationException::withMessages(['entity' => __('Choose an active legal entity.')]);
        }
    }

    private function manager(Organization $org, Membership $actor, string $permission): Membership
    {
        $current = Membership::query()->where('organization_id', $org->id)->whereKey($actor->id)->where('user_id', $actor->user_id)
            ->where('status', 'active')->lockForUpdate()->first();
        $user = $current === null ? null : User::query()->find($current->user_id);
        abort_unless($current !== null && $user !== null && $this->access->hasPermission($user, $org, $permission), 403);

        return $current;
    }

    private function reviews(FinancialConfigurationKind $kind, int $org, int $entity, int $version): Builder
    {
        return DB::table($kind->table())->where('organization_id', $org)->where('legal_entity_id', $entity)->where('version_id', $version);
    }

    /** @return array<string,mixed> */
    private static function storedSnapshot(string $json): array
    {
        $snapshot = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return is_array($snapshot) ? array_filter($snapshot, is_string(...), ARRAY_FILTER_USE_KEY) : [];
    }

    /** @param array<string,mixed> $snapshot */
    private static function fingerprint(array $snapshot): string
    {
        return hash('sha256', json_encode(self::canonical($snapshot), JSON_THROW_ON_ERROR));
    }

    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::canonical(...), $value);
    }
}
