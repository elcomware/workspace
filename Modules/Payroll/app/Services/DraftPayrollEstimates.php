<?php

namespace Modules\Payroll\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\People\EmploymentTerms;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Payroll\Models\PayrollEstimateEmployer;
use Modules\Payroll\Models\PayrollEstimateParameterVersion;

/** Separate, stateless development estimate. It cannot create a pay run or change a contract. */
final class DraftPayrollEstimates
{
    public const array METHODS = ['fixed', 'percent_of_base'];

    private const string MAX_AMOUNT = '9999999999999999.9999';

    public function __construct(
        private readonly LegalEntities $entities,
        private readonly EmploymentTerms $terms,
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
    ) {}

    public function development(): bool
    {
        $allowed = ['local', 'development', 'testing'];

        return app()->environment($allowed) && in_array(config('app.env'), $allowed, true);
    }

    /** @return array<string, mixed> */
    public function setup(Organization $organization, LegalEntitySummary $entity, string $date, bool $managesEmployers): array
    {
        $versions = PayrollEstimateParameterVersion::query()->where('organization_id', $organization->id)->where('legal_entity_id', $entity->id)
            ->when(! $this->development(), fn ($query) => $query->where('provenance', '!=', 'synthetic'))
            ->orderByDesc('effective_from')->orderByDesc('id')->limit(100)->get();
        // Select latest by effective date and ID first; do not revive an earlier
        // open-ended record after a later version expires.
        $active = PayrollEstimateParameterVersion::query()
            ->whereIn('id', self::latestIds('payroll_estimate_parameter_versions', 'code', $organization->id, $date, $entity->id))
            ->orderBy('code')->get()
            ->filter(fn (PayrollEstimateParameterVersion $p): bool => $p->currency === $entity->currency
                && $this->usable($p->provenance, $p->effective_to?->toDateString(), $date))
            ->map(self::parameterRow(...))->values()->all();
        $assignments = PayrollEstimateEmployer::query()
            ->whereIn('id', self::latestIds('payroll_estimate_employers', 'employment_contract_id', $organization->id, $date))
            ->get(['id', 'employment_contract_id', 'legal_entity_id', 'provenance', 'effective_to'])->keyBy('employment_contract_id');
        $eligible = [];
        $choices = [];
        foreach ($this->terms->estimateChoices($organization->id) as $term) {
            $assignment = $assignments->get($term['id']);
            $employerId = $assignment !== null && $this->usable($assignment->provenance, $assignment->effective_to?->toDateString(), $date)
                ? $assignment->legal_entity_id : null;
            $designation = ['contractId' => $term['id'], 'name' => $term['name'], 'currency' => $term['currency'], 'frequency' => $term['frequency']];
            if ($managesEmployers) {
                $choices[] = $designation + ['previewEmployerId' => $employerId];
            }
            if ($this->development() && $employerId === $entity->id && $term['currency'] === $entity->currency
                && self::covers($date, $term['starts'], $term['ends'])) {
                $eligible[] = $designation;
            }
        }

        return [
            'entityId' => $entity->id,
            'entityChoices' => array_map(static fn (LegalEntitySummary $e): array => ['id' => $e->id, 'name' => $e->name, 'country' => $e->country, 'currency' => $e->currency], $this->entities->forOrganization($organization->id)),
            'currency' => $entity->currency,
            'assessmentDate' => $date,
            'canPreview' => $this->development(),
            'canUseSynthetic' => $this->development(),
            'canRecordEmployer' => $managesEmployers,
            'parametersState' => $active === [] ? 'unconfigured' : 'configured_unverified',
            'activeParameters' => $active,
            'versions' => $versions->map(self::parameterRow(...))->all(),
            'eligibleContracts' => $eligible,
            'contractChoices' => $choices,
        ];
    }

    /** @param array{employment_contract_id:int,provenance:string,source_reference:string,effective_from:string,effective_to:?string} $data */
    public function recordEmployer(Organization $organization, Membership $actor, int $entityId, array $data): PayrollEstimateEmployer
    {
        $this->assertProvenance($data['provenance']);

        return DB::transaction(function () use ($organization, $actor, $entityId, $data): PayrollEstimateEmployer {
            $entity = $this->entities->lock($organization->id, $entityId);
            abort_if($entity === null, 404);
            $who = $this->currentManager($organization, $actor, 'access.manage');
            self::requireActiveEntity($entity);
            $term = $this->terms->lock($organization->id, $data['employment_contract_id']);
            abort_if($term === null, 404);
            if (! self::covers($data['effective_from'], $term->starts, $term->ends)) {
                throw ValidationException::withMessages(['effective_from' => __('The assertion must begin within the selected employment term.')]);
            }
            $row = PayrollEstimateEmployer::query()->create([
                ...$data, 'organization_id' => $organization->id, 'legal_entity_id' => $entity->id,
                'recorded_by' => $who->id, 'recorded_at' => now(),
            ]);
            $this->audit->record($organization, $who, 'payroll.estimate_employer.recorded', 'payroll_estimate_employer', $row->id, [
                'entity_id' => $entity->id, 'employment_contract_id' => $term->contractId, 'provenance' => $row->provenance,
            ]);

            return $row;
        });
    }

    /** @param array{code:string,label:string,method:string,value:string,provenance:string,source_reference:string,effective_from:string,effective_to:?string} $data */
    public function recordParameter(Organization $organization, Membership $actor, int $entityId, array $data): PayrollEstimateParameterVersion
    {
        $this->assertProvenance($data['provenance']);
        $value = $data['value'];
        if (! self::amount($value) || ($data['method'] === 'percent_of_base' && bccomp($value, '100', 4) > 0)) {
            throw ValidationException::withMessages(['value' => __('Enter a valid nonnegative amount, or a percentage no higher than 100.')]);
        }

        return DB::transaction(function () use ($organization, $actor, $entityId, $data, $value): PayrollEstimateParameterVersion {
            $entity = $this->entities->lock($organization->id, $entityId);
            abort_if($entity === null, 404);
            $who = $this->currentManager($organization, $actor, 'payroll.manage');
            self::requireActiveEntity($entity);
            $row = PayrollEstimateParameterVersion::query()->create([
                ...$data,
                'organization_id' => $organization->id,
                'legal_entity_id' => $entity->id,
                'currency' => $entity->currency,
                'recorded_by' => $who->id,
                'value' => bcadd($value, '0', 4),
                'recorded_at' => now(),
            ]);
            $this->audit->record($organization, $who, 'payroll.estimate_parameter.recorded', 'payroll_estimate_parameter', $row->id, [
                'entity_id' => $entity->id, 'code' => $row->code, 'provenance' => $row->provenance,
            ]);

            return $row;
        });
    }

    /** @return array<string, mixed> */
    public function preview(Organization $organization, LegalEntitySummary $entity, int $contractId, string $date, string $code): array
    {
        if (! $this->development()) {
            throw ValidationException::withMessages(['policy' => __('Payroll estimates are disabled until production policy verification is available.')]);
        }

        $term = $this->terms->find($organization->id, $contractId);
        abort_if($term === null, 404);
        $assertion = PayrollEstimateEmployer::query()->where('organization_id', $organization->id)->where('employment_contract_id', $contractId)
            ->whereDate('effective_from', '<=', $date)->orderByDesc('effective_from')->orderByDesc('id')->first();
        if ($assertion === null || $assertion->legal_entity_id !== $entity->id
            || ! $this->usable($assertion->provenance, $assertion->effective_to?->toDateString(), $date)
            || ! self::covers($date, $term->starts, $term->ends)) {
            throw ValidationException::withMessages(['contract_id' => __('This contract is not eligible for a draft estimate in the selected entity and date.')]);
        }
        if ($term->currency !== $entity->currency) {
            throw ValidationException::withMessages(['contract_id' => __('The contract and entity currencies differ. No currency conversion is used.')]);
        }
        $parameter = PayrollEstimateParameterVersion::query()->where('organization_id', $organization->id)
            ->where('legal_entity_id', $entity->id)->where('code', $code)->whereDate('effective_from', '<=', $date)
            ->orderByDesc('effective_from')->orderByDesc('id')->first();
        if ($parameter === null || $parameter->currency !== $entity->currency
            || ! $this->usable($parameter->provenance, $parameter->effective_to?->toDateString(), $date)) {
            throw ValidationException::withMessages(['policy' => __('No estimate parameter is configured for this entity and assessment date.')]);
        }
        $base = $term->basePayExact;
        $value = $parameter->value;
        if (! self::amount($base) || ! self::amount($value)) {
            throw ValidationException::withMessages(['policy' => __('The estimate needs a valid stored contract base and parameter value.')]);
        }
        $raw = $parameter->method === 'fixed' ? $value : bcdiv(bcmul($base, $value, 8), '100', 10);
        $amount = bcadd($raw, '0', 4);
        if (bccomp($raw, $amount, 10) !== 0) {
            throw ValidationException::withMessages(['policy' => __('This result needs rounding. No rounding rule is configured for the draft estimate.')]);
        }
        if (bccomp($amount, self::MAX_AMOUNT, 4) > 0) {
            throw ValidationException::withMessages(['policy' => __('The estimated amount is outside the supported range.')]);
        }

        return [
            'contractId' => $term->contractId, 'entityId' => $entity->id, 'currency' => $entity->currency,
            'assessmentDate' => $date, 'baseFrequency' => $term->frequency, 'base' => bcadd($base, '0', 4),
            'amount' => $amount, 'employerAssertionId' => $assertion->id, 'employerProvenance' => $assertion->provenance,
            'parameter' => self::parameterRow($parameter),
        ];
    }

    private static function latestIds(string $table, string $key, int $organizationId, string $date, ?int $entityId = null): Builder
    {
        $ranked = DB::table($table)->where('organization_id', $organizationId)->whereDate('effective_from', '<=', $date)
            ->when($entityId !== null, fn (Builder $query) => $query->where('legal_entity_id', $entityId))
            ->selectRaw($key === 'code'
                ? 'id, ROW_NUMBER() OVER (PARTITION BY code ORDER BY effective_from DESC, id DESC) AS rank_in_history'
                : 'id, ROW_NUMBER() OVER (PARTITION BY employment_contract_id ORDER BY effective_from DESC, id DESC) AS rank_in_history');

        return DB::query()->fromSub($ranked, 'observations')->where('rank_in_history', 1)->select('id');
    }

    /** @phpstan-assert-if-true numeric-string $value */
    private static function amount(?string $value): bool
    {
        return $value !== null && preg_match('/^[0-9]{1,16}(\.[0-9]{1,4})?$/D', $value) === 1;
    }

    private function assertProvenance(string $provenance): void
    {
        if ($provenance === 'synthetic' && ! $this->development()) {
            throw ValidationException::withMessages(['provenance' => __('Synthetic settings are only available in development.')]);
        }
    }

    private function usable(string $provenance, ?string $ends, string $date): bool
    {
        return ($provenance !== 'synthetic' || $this->development()) && ($ends === null || $date <= $ends);
    }

    private static function covers(string $date, string $starts, ?string $ends): bool
    {
        return $starts <= $date && ($ends === null || $date <= $ends);
    }

    private static function requireActiveEntity(LegalEntitySummary $entity): void
    {
        if ($entity->status !== 'active') {
            throw ValidationException::withMessages(['entity' => __('Choose an active legal entity.')]);
        }
    }

    private function currentManager(Organization $org, Membership $actor, string $permission): Membership
    {
        $membership = Membership::query()->where('organization_id', $org->id)->whereKey($actor->id)
            ->where('user_id', $actor->user_id)->where('status', 'active')->lockForUpdate()->first();
        $user = $membership === null ? null : User::query()->find($membership->user_id);
        abort_unless($membership !== null && $user !== null && $this->access->hasPermission($user, $org, $permission), 403);

        return $membership;
    }

    /** @return array<string, mixed> */
    public static function parameterRow(PayrollEstimateParameterVersion $parameter): array
    {
        return [
            'id' => $parameter->id, 'code' => $parameter->code, 'label' => $parameter->label, 'method' => $parameter->method,
            'value' => $parameter->value, 'currency' => $parameter->currency, 'provenance' => $parameter->provenance,
            'sourceReference' => $parameter->source_reference, 'effectiveFrom' => $parameter->effective_from->toDateString(),
            'effectiveTo' => $parameter->effective_to?->toDateString(), 'recordedAt' => $parameter->recorded_at->toIso8601String(),
        ];
    }
}
