<?php

namespace Modules\Finance\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Services\DraftInvoiceTaxEstimates;
use Modules\Finance\Services\FinanceEntities;

final class DraftInvoiceTaxEstimateController
{
    public function __construct(
        private readonly FinanceEntities $entities,
        private readonly AccessControl $access,
        private readonly DraftInvoiceTaxEstimates $estimates,
    ) {}

    public function policies(Request $request, Organization $organization): JsonResponse
    {
        $this->manager($request, $organization);
        $request->validate([
            'entity' => ['sometimes', 'required', 'integer', 'min:1'],
            'assessment_date' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
        ]);
        $entity = $this->entities->current($request, $organization);

        return $this->respond($this->estimates->policies($organization, $entity, $request->string('assessment_date', now()->toDateString())->toString()));
    }

    public function storePolicy(Request $request, Organization $organization): JsonResponse
    {
        $actor = $this->manager($request, $organization);
        $data = $request->validate([
            'entity' => ['required', 'integer', 'min:1'],
            'treatment' => ['required', Rule::in(DraftInvoiceTaxEstimates::TREATMENTS)],
            'rate' => ['nullable', 'string', 'regex:/^[0-9]{1,3}(\.[0-9]{1,4})?$/D'],
            'provenance' => ['required', Rule::in(['synthetic', 'unverified'])],
            'source_reference' => ['required', 'string', 'max:320'],
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ]);
        $source = trim($data['source_reference']);
        if (! self::safeSource($source)) {
            throw ValidationException::withMessages(['source_reference' => __('Use a short source citation or an HTTPS link without a query, fragment or credentials.')]);
        }
        $policy = $this->estimates->recordPolicy($organization, $actor, $request->integer('entity'), [
            'treatment' => $data['treatment'], 'rate' => $data['rate'] ?? null, 'provenance' => $data['provenance'],
            'source_reference' => $source, 'effective_from' => $data['effective_from'], 'effective_to' => $data['effective_to'] ?? null,
        ]);

        return $this->respond(['policy' => DraftInvoiceTaxEstimates::policyRow($policy)], 201);
    }

    public function showEstimate(Request $request, Organization $organization, int $invoice): JsonResponse
    {
        $this->manager($request, $organization);
        $request->validate(['entity' => ['sometimes', 'required', 'integer', 'min:1']]);
        $entity = $this->entities->current($request, $organization);

        return $this->respond($this->estimates->preview($organization, $entity, $invoice));
    }

    public function storeEstimate(Request $request, Organization $organization, int $invoice): JsonResponse
    {
        $actor = $this->manager($request, $organization);
        $data = $request->validate([
            'entity' => ['required', 'integer', 'min:1'],
            'treatment' => ['required', Rule::in(DraftInvoiceTaxEstimates::TREATMENTS)],
            'assessment_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
        ]);
        $estimate = $this->estimates->recordEstimate($organization, $actor, $request->integer('entity'), $invoice, $data['treatment'], $data['assessment_date']);

        return $this->respond(['invoiceId' => $invoice, 'state' => 'recorded', 'estimate' => DraftInvoiceTaxEstimates::estimateRow($estimate)], 201);
    }

    private function manager(Request $request, Organization $organization): Membership
    {
        $actor = $request->attributes->get('active_membership');
        $user = $request->user();
        abort_unless($actor instanceof Membership && $user instanceof User && $actor->user_id === $user->id
            && $this->access->hasPermission($user, $organization, 'finance.manage'), 403);

        return $actor;
    }

    private static function safeSource(string $source): bool
    {
        if ($source === '' || preg_match('/[?\p{Cc}\p{Cf}]/u', rawurldecode($source)) !== 0) {
            return false;
        }
        if (! str_contains($source, '://')) {
            return true;
        }
        $parts = parse_url($source);

        return $parts !== false && filter_var($source, FILTER_VALIDATE_URL) !== false
            && ($parts['scheme'] ?? '') === 'https'
            && ! isset($parts['query']) && ! isset($parts['fragment']) && ! isset($parts['user']) && ! isset($parts['pass']);
    }

    /** @param array<string, mixed> $payload */
    private function respond(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status, ['Cache-Control' => 'private, no-store']);
    }
}
