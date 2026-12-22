<?php

namespace Modules\Payroll\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\LegalEntities;
use App\Contracts\People\EmploymentTerms;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\FiscalYearBounds;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Payroll\Models\PayrollEstimateEmployer;
use Modules\Payroll\Models\PayrollEstimateParameterVersion;
use stdClass;

final class ReviewedPayrollDiscovery
{
    private const int PAGE = 20;

    public function __construct(
        private readonly AccessControl $access,
        private readonly LegalEntities $entities,
        private readonly EmploymentTerms $terms,
        private readonly ReviewedDraftPayrollEstimates $estimates,
    ) {}

    /** @return array<string,mixed> */
    public function forEntity(Organization $org, Membership $actor, int $entityId, string $assessment, ?int $selectedId, ?int $after, ?string $afterCode, ?int $beforeVersion): array
    {
        $actor = $this->estimates->manager($org, $actor, 'payroll.manage');
        $entity = $this->entities->find($org->id, $entityId);
        abort_if($entity === null, 404);
        $year = FiscalYearBounds::start($assessment, $entity->fiscalYearStartMonth);
        $yearEnd = $year->copy()->addYear()->subDay();
        if ($year->year < 1 || $yearEnd->year > 9999) {
            throw ValidationException::withMessages(['assessment_date' => __('Choose an assessment date within the supported fiscal calendar.')]);
        }
        $reason = $entity->status !== 'active' ? 'archived_entity' : $this->estimates->blockedReason();
        $today = now()->toDateString();
        $start = min($assessment, $today);
        $end = max($assessment, $today);
        $assignments = DB::table('payroll_estimate_employers')->where('organization_id', $org->id)
            ->where('legal_entity_id', $entityId)->where('provenance', 'unverified');
        if ($selectedId !== null) {
            abort_unless((clone $assignments)->where('employment_contract_id', $selectedId)->exists(), 404);
        }
        $page = (clone $assignments)->select('employment_contract_id')->distinct()
            ->when($after !== null, fn ($query) => $query->where('employment_contract_id', '>', $after))
            ->orderBy('employment_contract_id')->limit(self::PAGE + 1)->pluck('employment_contract_id');
        $ids = array_values($page->take(self::PAGE)->map(static fn (mixed $id): int => (int) $id)->all());
        $scopeIds = $selectedId === null ? $ids : array_values(array_unique([...$ids, $selectedId]));
        $history = DB::table('reviewed_payroll_estimates')->where('organization_id', $org->id)->where('legal_entity_id', $entityId)
            ->whereIntegerInRaw('employment_contract_id', $scopeIds)->distinct()->pluck('employment_contract_id')->flip();

        // Rank contract-wide first, not just among assertions for the chosen entity.
        $ranked = DB::table('payroll_estimate_employers')->where('organization_id', $org->id)
            ->when(DB::getDriverName() === 'pgsql', fn ($query) => $query->where('effective_from', '<=', $end), fn ($query) => $query->whereDate('effective_from', '<=', $end))
            ->whereIntegerInRaw('employment_contract_id', $scopeIds)
            ->selectRaw('id, ROW_NUMBER() OVER (PARTITION BY employment_contract_id ORDER BY effective_from DESC, id DESC) AS reviewed_rank');
        $activeEmployer = PayrollEstimateEmployer::query()->where('organization_id', $org->id)
            ->where('legal_entity_id', $entityId)
            ->whereIn('id', DB::query()->fromSub($ranked, 'ranked_employers')->where('reviewed_rank', 1)->select('id'))
            ->get()->keyBy('employment_contract_id');
        $candidateVersions = DB::table('payroll_employer_activations')->where('organization_id', $org->id)->where('legal_entity_id', $entityId)
            ->whereIntegerInRaw('version_id', $activeEmployer->modelKeys())
            ->where('starts_on', '<=', $start)->where('ends_on', '>=', $end)->pluck('version_id')->flip();
        $contracts = collect($this->terms->estimateChoices($org->id, $scopeIds))->keyBy('id')->map(function (array $choice) use ($org, $entity, $reason, $start, $end, $activeEmployer, $history, $candidateVersions): array {
            $id = $choice['id'];
            $version = $activeEmployer->get($id);
            $isCandidate = $reason === null && $version !== null && $candidateVersions->has($version->id)
                && $choice['currency'] === $entity->currency && $choice['starts'] <= $start
                && ($choice['ends'] === null || $choice['ends'] >= $end)
                && $this->estimates->isEmployerCandidate($org, $entity, $version, $start, $end);
            $hasHistory = $history->has($id);

            return [
                'id' => $id, 'name' => $choice['name'], 'frequency' => $choice['frequency'], 'currency' => $choice['currency'],
                'state' => $isCandidate ? 'candidate' : ($hasHistory ? 'history_only' : 'not_active'), 'hasHistory' => $hasHistory,
            ];
        });

        $ranked = DB::table('payroll_estimate_parameter_versions')->where('organization_id', $org->id)
            ->where('legal_entity_id', $entityId)
            ->when(DB::getDriverName() === 'pgsql', fn ($query) => $query->where('effective_from', '<=', $end), fn ($query) => $query->whereDate('effective_from', '<=', $end))
            ->when($afterCode !== null, fn ($query) => $query->where('code', '>', $afterCode))
            ->selectRaw('id, ROW_NUMBER() OVER (PARTITION BY code ORDER BY effective_from DESC, id DESC) AS reviewed_rank');
        $parameters = PayrollEstimateParameterVersion::query()->where('organization_id', $org->id)->where('legal_entity_id', $entityId)
            ->where('provenance', 'unverified')
            ->whereIn('id', DB::query()->fromSub($ranked, 'ranked_parameters')->where('reviewed_rank', 1)->select('id'))
            ->orderBy('code')->limit(self::PAGE + 1)->get();

        $candidateParameters = DB::table('payroll_parameter_activations')->where('organization_id', $org->id)->where('legal_entity_id', $entityId)
            ->whereIntegerInRaw('version_id', $parameters->modelKeys())
            ->where('starts_on', '<=', $start)->where('ends_on', '>=', $end)->pluck('version_id')->flip();
        $employerVersions = collect();
        if ($selectedId !== null && in_array('access.manage', $this->access->effectivePermissionCodes($actor), true)) {
            $employerVersions = (clone $assignments)->where('employment_contract_id', $selectedId)
                ->when($beforeVersion !== null, fn ($query) => $query->where('id', '<', $beforeVersion))
                ->orderByDesc('id')->limit(self::PAGE + 1)->get(['id', 'employment_contract_id', 'legal_entity_id', 'effective_from', 'effective_to']);
        }

        return [
            'entityId' => $entityId, 'currency' => $entity->currency, 'assessmentDate' => $assessment,
            'fiscalYearStartsOn' => $year->toDateString(), 'fiscalYearEndsOn' => $yearEnd->toDateString(), 'reason' => $reason,
            'contracts' => array_values($contracts->only($ids)->sortKeys()->all()),
            'selectedContract' => $selectedId === null ? null : $contracts->get($selectedId),
            'nextContractAfter' => $page->count() > self::PAGE ? $ids[self::PAGE - 1] : null,
            'parameters' => $parameters->take(self::PAGE)->map(fn (PayrollEstimateParameterVersion $version): array => [
                'id' => $version->id, 'code' => $version->code, 'label' => $version->label,
                'state' => $reason === null && $candidateParameters->has($version->id) && $this->estimates->isParameterCandidate($org, $entity, $version, $start, $end)
                    ? 'candidate' : 'not_active',
            ])->values()->all(),
            'nextParameterAfter' => $parameters->count() > self::PAGE ? $parameters[self::PAGE - 1]->code : null,
            'employerVersions' => $employerVersions->take(self::PAGE)->map(static fn (stdClass $version): array => [
                'id' => (int) $version->id, 'contractId' => (int) $version->employment_contract_id, 'entityId' => (int) $version->legal_entity_id,
                'effectiveFrom' => substr((string) $version->effective_from, 0, 10),
                'effectiveTo' => $version->effective_to === null ? null : substr((string) $version->effective_to, 0, 10),
                'evidenceLabel' => 'EMP-'.(string) $version->id,
            ])->values()->all(),
            'nextEmployerBefore' => $employerVersions->count() > self::PAGE ? (int) $employerVersions[self::PAGE - 1]->id : null,
        ];
    }
}
