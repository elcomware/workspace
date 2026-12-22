<?php

namespace Modules\Payroll\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\LegalEntities;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\ValidationException;
use Modules\Payroll\Services\DraftPayrollEstimates;

final class DraftPayrollEstimateController
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly LegalEntities $entities,
        private readonly DraftPayrollEstimates $estimate,
    ) {}

    public function setup(Request $request, Organization $organization): JsonResponse
    {
        $actor = $this->manager($request, $organization, 'payroll.manage');
        $data = $request->validate([
            'entity' => ['sometimes', 'required', 'integer', 'min:1'],
            'assessment_date' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
        ]);
        $entity = isset($data['entity']) ? $this->entities->find($organization->id, (int) $data['entity']) : $this->entities->primary($organization->id);
        abort_if($entity === null, 404);
        $codes = $this->access->effectivePermissionCodes($actor);

        return $this->respond($this->estimate->setup($organization, $entity, $data['assessment_date'] ?? now()->toDateString(), in_array('access.manage', $codes, true)));
    }

    public function storeEmployer(Request $request, Organization $organization): JsonResponse
    {
        $actor = $this->manager($request, $organization, 'access.manage');
        $data = $request->validate(self::sourceRules() + ['contract_id' => ['required', 'integer', 'min:1']]);
        $assertion = $this->estimate->recordEmployer($organization, $actor, (int) $data['entity'], [
            'employment_contract_id' => (int) $data['contract_id'],
            'provenance' => $data['provenance'],
            'source_reference' => self::source($data['source_reference']),
            'effective_from' => $data['effective_from'],
            'effective_to' => $data['effective_to'] ?? null,
        ]);

        return $this->respond([
            'assertion' => [
                'id' => $assertion->id, 'contractId' => $assertion->employment_contract_id, 'entityId' => $assertion->legal_entity_id,
                'provenance' => $assertion->provenance, 'effectiveFrom' => $assertion->effective_from->toDateString(),
                'effectiveTo' => $assertion->effective_to?->toDateString(), 'recordedAt' => $assertion->recorded_at->toIso8601String(),
            ],
        ], 201);
    }

    public function storeParameter(Request $request, Organization $organization): JsonResponse
    {
        $actor = $this->manager($request, $organization, 'payroll.manage');
        $data = $request->validate(self::sourceRules() + [
            'code' => ['required', 'string', 'regex:/^[A-Za-z][A-Za-z0-9_-]{0,39}$/D'],
            'label' => ['required', 'string', 'max:120'],
            'method' => ['required', Rule::in(DraftPayrollEstimates::METHODS)],
            'value' => ['required', 'string', 'regex:/^[0-9]{1,16}(\.[0-9]{1,4})?$/D'],
        ]);
        $parameter = $this->estimate->recordParameter($organization, $actor, (int) $data['entity'], [
            'code' => strtolower($data['code']),
            'label' => $data['label'],
            'method' => $data['method'],
            'value' => $data['value'],
            'provenance' => $data['provenance'],
            'source_reference' => self::source($data['source_reference']),
            'effective_from' => $data['effective_from'],
            'effective_to' => $data['effective_to'] ?? null,
        ]);

        return $this->respond(['parameter' => DraftPayrollEstimates::parameterRow($parameter)], 201);
    }

    public function preview(Request $request, Organization $organization): JsonResponse
    {
        $this->manager($request, $organization, 'payroll.manage');
        $data = $request->validate([
            'entity' => ['required', 'integer', 'min:1'],
            'contract_id' => ['required', 'integer', 'min:1'],
            'assessment_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
            'code' => ['required', 'string', 'regex:/^[A-Za-z][A-Za-z0-9_-]{0,39}$/D'],
        ]);
        $entity = $this->entities->find($organization->id, (int) $data['entity']);
        abort_if($entity === null, 404);

        return $this->respond(['estimate' => $this->estimate->preview($organization, $entity, (int) $data['contract_id'], $data['assessment_date'], strtolower($data['code']))]);
    }

    /** @return array<string, list<string|In>> */
    private static function sourceRules(): array
    {
        return [
            'entity' => ['required', 'integer', 'min:1'],
            'provenance' => ['required', Rule::in(['unverified', 'synthetic'])],
            'source_reference' => ['required', 'string', 'max:320'],
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ];
    }

    private static function source(string $source): string
    {
        $source = trim($source);
        $safe = $source !== '' && preg_match('/[?\p{Cc}\p{Cf}]/u', rawurldecode($source)) === 0;
        if ($safe && str_contains($source, '://')) {
            $parts = parse_url($source);
            $safe = $parts !== false && filter_var($source, FILTER_VALIDATE_URL) !== false
                && ($parts['scheme'] ?? '') === 'https'
                && ! isset($parts['query']) && ! isset($parts['fragment']) && ! isset($parts['user']) && ! isset($parts['pass']);
        }
        if (! $safe) {
            throw ValidationException::withMessages(['source_reference' => __('Use a short source citation or an HTTPS link without a query, fragment or credentials.')]);
        }

        return $source;
    }

    private function manager(Request $request, Organization $organization, string $permission): Membership
    {
        $actor = $request->attributes->get('active_membership');
        $user = $request->user();
        abort_unless($actor instanceof Membership && $user instanceof User && $actor->user_id === $user->id
            && $this->access->hasPermission($user, $organization, $permission), 403);

        return $actor;
    }

    /** @param array<string, mixed> $payload */
    private function respond(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status, ['Cache-Control' => 'private, no-store']);
    }
}
