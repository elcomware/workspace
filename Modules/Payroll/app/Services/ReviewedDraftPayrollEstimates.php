<?php

namespace Modules\Payroll\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Calendar\AccountingYearWindow;
use App\Contracts\People\EmploymentTerm;
use App\Contracts\People\EmploymentTerms;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\FinancialConfigurationKind;
use App\Support\FinancialConfigurationReviews;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Payroll\Models\PayrollEstimateEmployer;
use Modules\Payroll\Models\PayrollEstimateParameterVersion;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** @phpstan-type Authority array{approvalId:int,fingerprint:string,authorUserId:int,requesterUserId:int,assessment:array{assessment_date:string,source_revision:string,basis:string,rounding_mode:string,rounding_scale:int|null}} */
final class ReviewedDraftPayrollEstimates
{
    private const string MAX_AMOUNT = '9999999999999999.9999';

    public function __construct(
        private readonly LegalEntities $entities,
        private readonly EmploymentTerms $terms,
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly FinancialConfigurationReviews $reviews,
        private readonly ReviewedPayrollCalendar $calendar,
    ) {}

    public function blockedReason(): ?string
    {
        if (config('payroll-estimates.reviewed_draft_estimates') !== true) {
            return 'disabled';
        }

        return DB::getDriverName() === 'pgsql' ? null : 'requires_postgresql';
    }

    public function manager(Organization $org, Membership $actor, string $permission, bool $lock = false): Membership
    {
        $member = Membership::query()->where('organization_id', $org->id)->whereKey($actor->id)
            ->where('user_id', $actor->user_id)->where('status', 'active')->when($lock, fn ($query) => $query->lockForUpdate())->first();
        $user = $member === null ? null : User::query()->find($member->user_id);
        abort_unless($member !== null && $user !== null && $user->hasVerifiedEmail()
            && $this->access->hasPermission($user, $org, $permission), 403);

        return $member;
    }

    /** The caller provides the newest version after ranking the entire contract history. */
    public function isEmployerCandidate(Organization $org, LegalEntitySummary $entity, PayrollEstimateEmployer $version, string $start, string $end, AccountingYearWindow $year): bool
    {
        $term = $this->terms->find($org->id, $version->employment_contract_id);

        return $term !== null && self::covers($term, $start, $end)
            && $this->effectiveActivation($org, $entity->id, FinancialConfigurationKind::PayrollEmployer, $version,
                $this->authority($org, $entity, $version, $term), $start, $end, $year) !== null;
    }

    /** The caller provides the newest version after ranking the selected entity and code. */
    public function isParameterCandidate(Organization $org, LegalEntitySummary $entity, PayrollEstimateParameterVersion $version, string $start, string $end, AccountingYearWindow $year): bool
    {
        return $this->effectiveActivation($org, $entity->id, FinancialConfigurationKind::Payroll, $version,
            $this->authority($org, $entity, $version, null), $start, $end, $year) !== null;
    }

    /** @return array<string,mixed> */
    public function state(Organization $org, Membership $actor, int $entityId, FinancialConfigurationKind $kind, int $versionId): array
    {
        $this->manager($org, $actor, 'access.manage');
        $entity = $this->entity($org, $entityId);
        $version = $this->version($org, $entityId, $kind, $versionId);
        $term = $version instanceof PayrollEstimateEmployer ? $this->terms->find($org->id, $version->employment_contract_id) : null;
        $authority = $this->authority($org, $entity, $version, $term);
        $activation = $this->activations($org, $entityId, $kind)->where('version_id', $versionId)->first();

        $startsOn = max(now()->toDateString(), $version->effective_from->toDateString(), $term->starts ?? '');
        $year = $activation === null && $entity->status === 'active' ? $this->calendar->forDate($org->id, $entity, $startsOn) : null;

        return [
            'reason' => $this->blockedReason(),
            'fiscalYear' => $year === null ? null : ['start' => $year->start, 'end' => $year->end, 'startsOn' => $startsOn],
            'canActivate' => $year !== null && $this->blockedReason() === null && $authority !== null
                && ! in_array($actor->user_id, [$authority['authorUserId'], $authority['requesterUserId']], true)
                && ($version->effective_to === null || $version->effective_to->toDateString() >= $startsOn)
                && ($term === null || $term->ends === null || $term->ends >= $startsOn),
            'activation' => $activation === null ? null : $this->activationState($org, $entityId, $kind, $activation),
        ];
    }

    /** @return array<string,mixed> */
    public function activate(Organization $org, Membership $actor, int $entityId, FinancialConfigurationKind $kind, int $versionId, string $start, string $end): array
    {
        return DB::transaction(function () use ($org, $actor, $entityId, $kind, $versionId, $start, $end): array {
            $entity = $this->entity($org, $entityId, true);
            $actor = $this->manager($org, $actor, 'access.manage', true);
            $version = $this->version($org, $entityId, $kind, $versionId);
            self::requireActiveEntity($entity);
            $this->requireEnabled();
            $term = $version instanceof PayrollEstimateEmployer ? $this->terms->lock($org->id, $version->employment_contract_id) : null;
            $this->manager($org, $actor, 'access.manage');
            $authority = $this->authority($org, $entity, $version, $term);
            if ($authority === null || in_array($actor->user_id, [$authority['authorUserId'], $authority['requesterUserId']], true)) {
                throw ValidationException::withMessages(['review' => __('An exact independent approval and a separate activator are required.')]);
            }
            if ($start < now()->toDateString() || $start < $version->effective_from->toDateString() || $end < $start
                || ($version->effective_to !== null && $end > $version->effective_to->toDateString())
                || ($term !== null && ! self::covers($term, $start, $end))) {
                throw ValidationException::withMessages(['starts_on' => __('Choose a prospective window within the reviewed version’s effective dates.')]);
            }
            $year = $this->calendar->forDate($org->id, $entity, $start);
            if ($year === null) {
                throw ValidationException::withMessages(['starts_on' => __('The fiscal year is not recorded for this date.')]);
            }
            if ($end > $year->end) {
                throw ValidationException::withMessages(['ends_on' => __('The activation must end within one fiscal year.')]);
            }
            $query = $this->activations($org, $entityId, $kind);
            if ((clone $query)->where('version_id', $versionId)->exists()) {
                throw ValidationException::withMessages(['review' => __('This version has already been activated. Add and review a new version.')]);
            }
            $id = $query->insertGetId([
                'organization_id' => $org->id, 'legal_entity_id' => $entityId, 'version_id' => $versionId,
                'approval_id' => $authority['approvalId'], 'fingerprint' => $authority['fingerprint'],
                'starts_on' => $start, 'ends_on' => $end, 'fiscal_year_starts_on' => $year->start,
                'fiscal_year_ends_on' => $year->end, 'activated_by' => $actor->id, 'activated_at' => now(),
            ]);
            $this->audit->record($org, $actor, 'payroll.reviewed_estimate_activation.created', 'reviewed_payroll_activation', $id, [
                'kind' => $kind->value, 'entity_id' => $entityId, 'version_id' => $versionId, 'approval_id' => $authority['approvalId'],
            ]);

            return $this->activationState($org, $entityId, $kind, $query->where('id', $id)->firstOrFail());
        });
    }

    /** @return array<string,mixed> */
    public function revoke(Organization $org, Membership $actor, int $entityId, FinancialConfigurationKind $kind, int $versionId): array
    {
        return DB::transaction(function () use ($org, $actor, $entityId, $kind, $versionId): array {
            $this->entity($org, $entityId, true);
            $actor = $this->manager($org, $actor, 'access.manage', true);
            $activation = $this->activations($org, $entityId, $kind)->where('version_id', $versionId)->firstOrFail();
            $query = $this->revocations($org, $entityId, $kind, (int) $activation->id);
            if (! $query->exists()) {
                $id = $query->insertGetId([
                    'organization_id' => $org->id, 'legal_entity_id' => $entityId, 'activation_id' => (int) $activation->id,
                    'revoked_by' => $actor->id, 'revoked_at' => now(),
                ]);
                $this->audit->record($org, $actor, 'payroll.reviewed_estimate_activation.revoked', 'reviewed_payroll_revocation', $id, [
                    'kind' => $kind->value, 'entity_id' => $entityId, 'version_id' => $versionId, 'activation_id' => (int) $activation->id,
                ]);
            }

            return $this->activationState($org, $entityId, $kind, $activation);
        });
    }

    /** @return array<string,mixed> */
    public function history(Organization $org, Membership $actor, int $entityId, int $contractId, ?int $before, ?string $fiscalStart): array
    {
        $this->manager($org, $actor, 'payroll.manage');
        $this->entity($org, $entityId);
        abort_unless(PayrollEstimateEmployer::query()->where('organization_id', $org->id)->where('legal_entity_id', $entityId)
            ->where('employment_contract_id', $contractId)->exists(), 404);
        $rows = $this->estimates($org, $entityId, $contractId)
            ->when($fiscalStart !== null, fn (Builder $query) => $query->where('fiscal_year_starts_on', $fiscalStart))
            ->when($before !== null, fn (Builder $query) => $query->where('id', '<', $before))
            ->orderByDesc('id')->limit(51)->get();

        return [
            'internalDraftOnly' => true, 'reason' => $this->blockedReason(),
            'estimates' => $rows->take(50)->map(self::estimateState(...))->values()->all(),
            'nextBefore' => $rows->count() > 50 ? (int) $rows[49]->id : null,
        ];
    }

    /** @return array<string,mixed> */
    public function estimate(Organization $org, Membership $actor, int $entityId, int $contractId, string $code, string $date): array
    {
        return DB::transaction(function () use ($org, $actor, $entityId, $contractId, $code, $date): array {
            $entity = $this->entity($org, $entityId, true);
            $actor = $this->manager($org, $actor, 'payroll.manage', true);
            $term = $this->terms->lock($org->id, $contractId);
            abort_if($term === null, 404);
            $this->manager($org, $actor, 'payroll.manage');
            self::requireActiveEntity($entity);
            $this->requireEnabled();

            $today = now()->toDateString();
            $start = min($today, $date);
            $end = max($today, $date);
            $year = $this->calendar->forDate($org->id, $entity, $date);
            if ($year === null) {
                throw ValidationException::withMessages(['assessment_date' => __('The fiscal year is not recorded for this date.')]);
            }
            if ($start < $year->start || $end > $year->end) {
                throw ValidationException::withMessages(['assessment_date' => __('Choose an assessment date in the current fiscal year.')]);
            }
            // Employer precedence is contract-wide, including moves to other legal entities.
            $employer = PayrollEstimateEmployer::query()->where('organization_id', $org->id)->where('employment_contract_id', $contractId)
                ->where('effective_from', '<=', $end)->orderByDesc('effective_from')->orderByDesc('id')->first();
            if ($employer === null || $employer->legal_entity_id !== $entityId || $term->currency !== $entity->currency || ! self::covers($term, $start, $end)) {
                self::unavailable('contract_id');
            }
            $employerAuthority = $this->authority($org, $entity, $employer, $term);
            $employerActivation = $this->effectiveActivation($org, $entityId, FinancialConfigurationKind::PayrollEmployer, $employer, $employerAuthority, $start, $end, $year);
            if ($employerActivation === null || $employerAuthority === null) {
                self::unavailable('contract_id');
            }

            $parameter = PayrollEstimateParameterVersion::query()->where('organization_id', $org->id)->where('legal_entity_id', $entityId)
                ->where('code', $code)->where('effective_from', '<=', $end)->orderByDesc('effective_from')->orderByDesc('id')->first();
            if ($parameter === null || $parameter->currency !== $entity->currency) {
                self::unavailable('policy');
            }
            $parameterAuthority = $this->authority($org, $entity, $parameter, null);
            $parameterActivation = $this->effectiveActivation($org, $entityId, FinancialConfigurationKind::Payroll, $parameter, $parameterAuthority, $start, $end, $year);
            if ($parameterActivation === null || $parameterAuthority === null) {
                self::unavailable('policy');
            }

            $base = $term->basePayExact;
            $value = $parameter->value;
            if (! self::validAmount($base) || ! self::validAmount($value)) {
                self::unavailableAmount();
            }
            $basis = $parameterAuthority['assessment'];
            $raw = $parameter->method === 'fixed' ? $value : bcdiv(bcmul($base, $value, 8), '100', 10);
            $amount = self::rounded($raw, $basis['rounding_mode'], $basis['rounding_scale']);
            if (bccomp($amount, self::MAX_AMOUNT, 4) > 0) {
                self::unavailableAmount();
            }
            $estimates = $this->estimates($org, $entityId, $contractId);
            $id = $estimates->insertGetId([
                'organization_id' => $org->id, 'legal_entity_id' => $entityId, 'employment_contract_id' => $contractId,
                'parameter_activation_id' => (int) $parameterActivation->id, 'employer_activation_id' => (int) $employerActivation->id,
                'assessment_date' => $date, 'fiscal_year_starts_on' => (string) $parameterActivation->fiscal_year_starts_on,
                'fiscal_year_ends_on' => (string) $parameterActivation->fiscal_year_ends_on,
                'code' => $code, 'currency' => $term->currency, 'frequency' => $term->frequency,
                'base' => $base, 'value' => $value, 'amount' => $amount, 'recorded_by' => $actor->id,
                'contract_fingerprint' => hash('sha256', json_encode([$contractId, $term->starts, $term->ends, $term->currency, $term->frequency, $base], JSON_THROW_ON_ERROR)),
                'calculation_basis' => json_encode([
                    ...$basis, 'algorithm' => 'reviewed_payroll_parameter_v1', 'method' => $parameter->method,
                    'parameter_version_id' => $parameter->id, 'parameter_review_fingerprint' => $parameterAuthority['fingerprint'],
                    'employer_version_id' => $employer->id, 'employer_review_fingerprint' => $employerAuthority['fingerprint'],
                ], JSON_THROW_ON_ERROR), 'recorded_at' => now(),
            ]);
            $this->audit->record($org, $actor, 'payroll.reviewed_draft_estimate.recorded', 'reviewed_payroll_estimate', $id, [
                'entity_id' => $entityId, 'parameter_activation_id' => (int) $parameterActivation->id, 'employer_activation_id' => (int) $employerActivation->id,
            ]);

            return self::estimateState($estimates->where('id', $id)->firstOrFail());
        });
    }

    /** @return Authority|null */
    private function authority(Organization $org, LegalEntitySummary $entity, PayrollEstimateParameterVersion|PayrollEstimateEmployer $version, ?EmploymentTerm $term): ?array
    {
        if ($version instanceof PayrollEstimateEmployer) {
            if ($term === null || $term->currency !== $entity->currency) {
                return null;
            }
            $projection = PayrollReviewedVersions::employer($version, $term);
            if ($projection === null) {
                return null;
            }
            $approval = $this->reviews->approvedAuthority($org, FinancialConfigurationKind::PayrollEmployer, $entity, $version->id, $projection);

            return ($approval['assessment']['basis'] ?? null) === 'employment_relationship'
                && $approval['assessment']['rounding_mode'] === 'none' && $approval['assessment']['rounding_scale'] === null ? $approval : null;
        }

        if ($version->currency !== $entity->currency || ! in_array($version->method, DraftPayrollEstimates::METHODS, true)) {
            return null;
        }
        $approval = $this->reviews->approvedAuthority($org, FinancialConfigurationKind::Payroll, $entity, $version->id, PayrollReviewedVersions::parameter($version));
        $assessment = $approval['assessment'] ?? null;
        if ($assessment === null || $assessment['basis'] !== ($version->method === 'fixed' ? 'fixed_amount' : 'contractual_base')
            || ! in_array($assessment['rounding_mode'], ['none', 'toward_zero', 'half_up', 'half_even'], true)
            || ($assessment['rounding_mode'] === 'none' ? $assessment['rounding_scale'] !== null
                : ($assessment['rounding_scale'] === null || $assessment['rounding_scale'] < 0 || $assessment['rounding_scale'] > 4))) {
            return null;
        }

        return $approval;
    }

    /** @param Authority|null $authority */
    private function effectiveActivation(Organization $org, int $entityId, FinancialConfigurationKind $kind, PayrollEstimateParameterVersion|PayrollEstimateEmployer $version, ?array $authority, string $start, string $end, AccountingYearWindow $year): ?stdClass
    {
        $activation = $this->activations($org, $entityId, $kind)->where('version_id', $version->id)->first();
        if ($authority === null || $activation === null || (int) $activation->approval_id !== $authority['approvalId']
            || (string) $activation->fiscal_year_starts_on !== $year->start || (string) $activation->fiscal_year_ends_on !== $year->end
            || ! hash_equals((string) $activation->fingerprint, $authority['fingerprint'])
            || $start < $version->effective_from->toDateString() || $start < (string) $activation->starts_on || $end > (string) $activation->ends_on
            || ($version->effective_to !== null && $end > $version->effective_to->toDateString())
            || $this->revocations($org, $entityId, $kind, (int) $activation->id)->exists()) {
            return null;
        }

        return $activation;
    }

    private function entity(Organization $org, int $id, bool $lock = false): LegalEntitySummary
    {
        $entity = $lock ? $this->entities->lock($org->id, $id) : $this->entities->find($org->id, $id);
        abort_if($entity === null, 404);

        return $entity;
    }

    private function version(Organization $org, int $entity, FinancialConfigurationKind $kind, int $id): PayrollEstimateParameterVersion|PayrollEstimateEmployer
    {
        if ($kind === FinancialConfigurationKind::PayrollEmployer) {
            return PayrollEstimateEmployer::query()->where('organization_id', $org->id)->where('legal_entity_id', $entity)->whereKey($id)->firstOrFail();
        }

        return PayrollEstimateParameterVersion::query()->where('organization_id', $org->id)->where('legal_entity_id', $entity)->whereKey($id)->firstOrFail();
    }

    private function activations(Organization $org, int $entity, FinancialConfigurationKind $kind): Builder
    {
        $table = $kind === FinancialConfigurationKind::PayrollEmployer ? 'payroll_employer_activations' : 'payroll_parameter_activations';

        return DB::table($table)->where('organization_id', $org->id)->where('legal_entity_id', $entity);
    }

    private function revocations(Organization $org, int $entity, FinancialConfigurationKind $kind, int $activation): Builder
    {
        $table = $kind === FinancialConfigurationKind::PayrollEmployer ? 'payroll_employer_revocations' : 'payroll_parameter_revocations';

        return DB::table($table)->where('organization_id', $org->id)->where('legal_entity_id', $entity)->where('activation_id', $activation);
    }

    private function estimates(Organization $org, int $entity, int $contract): Builder
    {
        return DB::table('reviewed_payroll_estimates')->where('organization_id', $org->id)
            ->where('legal_entity_id', $entity)->where('employment_contract_id', $contract);
    }

    /** @return array<string,mixed> */
    private function activationState(Organization $org, int $entity, FinancialConfigurationKind $kind, stdClass $row): array
    {
        $revocation = $this->revocations($org, $entity, $kind, (int) $row->id)->first();

        return [
            'id' => (int) $row->id, 'versionId' => (int) $row->version_id, 'startsOn' => (string) $row->starts_on, 'endsOn' => (string) $row->ends_on,
            'fiscalYearStartsOn' => (string) $row->fiscal_year_starts_on, 'fiscalYearEndsOn' => (string) $row->fiscal_year_ends_on,
            'activatedAt' => (string) $row->activated_at, 'revokedAt' => $revocation === null ? null : (string) $revocation->revoked_at,
        ];
    }

    /** @return array<string,mixed> */
    private static function estimateState(stdClass $row): array
    {
        return [
            'id' => (int) $row->id, 'code' => (string) $row->code, 'assessmentDate' => (string) $row->assessment_date,
            'fiscalYearStartsOn' => (string) $row->fiscal_year_starts_on, 'fiscalYearEndsOn' => (string) $row->fiscal_year_ends_on,
            'currency' => (string) $row->currency, 'frequency' => (string) $row->frequency, 'base' => (string) $row->base,
            'value' => (string) $row->value, 'amount' => (string) $row->amount,
            'calculationBasis' => json_decode((string) $row->calculation_basis, true, flags: JSON_THROW_ON_ERROR),
            'recordedAt' => (string) $row->recorded_at,
        ];
    }

    private static function covers(EmploymentTerm $term, string $start, string $end): bool
    {
        return $term->starts <= $start && ($term->ends === null || $term->ends >= $end);
    }

    private static function requireActiveEntity(LegalEntitySummary $entity): void
    {
        if ($entity->status !== 'active') {
            throw ValidationException::withMessages(['entity' => __('Choose an active legal entity.')]);
        }
    }

    private function requireEnabled(): void
    {
        if (($reason = $this->blockedReason()) !== null) {
            throw new HttpException(409, $reason);
        }
    }

    private static function unavailable(string $field): never
    {
        $message = $field === 'contract_id' ? __('No reviewed employer assignment is active for both dates.')
            : __('No reviewed payroll parameter is active for both dates.');

        throw ValidationException::withMessages([$field => $message]);
    }

    private static function unavailableAmount(): never
    {
        throw ValidationException::withMessages(['policy' => __('The amount cannot be stored exactly under the reviewed payroll calculation method.')]);
    }

    /** @phpstan-assert-if-true numeric-string $value */
    private static function validAmount(?string $value): bool
    {
        return $value !== null && preg_match('/^[0-9]{1,16}(\.[0-9]{1,4})?$/D', $value) === 1;
    }

    /**
     * @param  numeric-string  $amount
     * @return numeric-string
     */
    private static function rounded(string $amount, string $mode, ?int $scale): string
    {
        if ($mode === 'none') {
            if (bccomp($amount, bcadd($amount, '0', 4), 10) !== 0) {
                self::unavailableAmount();
            }

            return bcadd($amount, '0', 4);
        }
        abort_unless($scale !== null && $scale >= 0 && $scale <= 4, 500);
        $truncated = bcadd($amount, '0', $scale);
        if ($mode === 'toward_zero') {
            return bcadd($truncated, '0', 4);
        }
        $unit = bcdiv('1', bcpow('10', (string) $scale, 0), $scale);
        $side = bccomp(bcsub($amount, $truncated, 10), bcdiv($unit, '2', $scale + 1), 10);
        $odd = (int) substr($truncated, -1) % 2 !== 0;

        return bcadd($truncated, $side > 0 || ($side === 0 && ($mode === 'half_up' || $odd)) ? $unit : '0', 4);
    }
}
