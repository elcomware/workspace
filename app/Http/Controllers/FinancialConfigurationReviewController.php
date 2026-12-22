<?php

namespace App\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\FinancialConfigurationKind;
use App\Support\FinancialConfigurationReviews;
use App\Support\FinancialConfigurationVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

abstract class FinancialConfigurationReviewController
{
    public function __construct(private readonly AccessControl $access, private readonly FinancialConfigurationReviews $reviews) {}

    abstract protected function kind(): FinancialConfigurationKind;

    abstract protected function version(int $organizationId, int $entityId, int $versionId): ?FinancialConfigurationVersion;

    public function show(Request $request, Organization $organization, int $version): JsonResponse
    {
        $actor = $this->actor($request, $organization, $this->kind()->permission());
        $request->validate(['entity' => ['required', 'integer', 'min:1']]);

        return self::respond($this->reviews->view($organization, $actor, $this->kind(), $request->integer('entity'), $version, $this->version(...)));
    }

    public function store(Request $request, Organization $organization, int $version): JsonResponse
    {
        $actor = $this->actor($request, $organization, $this->kind()->permission());
        $data = $request->validate([
            'entity' => ['required', 'integer', 'min:1'],
            'reviewer_id' => ['required', 'integer', 'min:1'],
            'assessment_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
            'source_revision' => ['required', 'string', 'max:160'],
            'basis' => ['required', Rule::in(['exclusive_net', 'fixed_amount', 'contractual_base', 'employment_relationship'])],
            'rounding_mode' => ['required', Rule::in(['none', 'toward_zero', 'half_up', 'half_even'])],
            'rounding_scale' => ['nullable', 'integer', 'between:0,4'],
        ]);
        $source = trim($data['source_revision']);
        if ($source === '' || preg_match('/[?\p{Cc}\p{Cf}]/u', rawurldecode($source)) !== 0 || str_contains($source, '://')) {
            throw ValidationException::withMessages(['source_revision' => __('Record a short source edition or document identifier without a link.')]);
        }

        return self::respond($this->reviews->request($organization, $actor, $this->kind(), (int) $data['entity'], $version, (int) $data['reviewer_id'], [
            'assessment_date' => $data['assessment_date'], 'source_revision' => $source, 'basis' => $data['basis'],
            'rounding_mode' => $data['rounding_mode'], 'rounding_scale' => isset($data['rounding_scale']) ? (int) $data['rounding_scale'] : null,
        ], $this->version(...)), 201);
    }

    public function decide(Request $request, Organization $organization, int $version): JsonResponse
    {
        $actor = $this->actor($request, $organization, 'access.manage');
        $data = $request->validate([
            'entity' => ['required', 'integer', 'min:1'],
            'fingerprint' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
        ]);

        return self::respond($this->reviews->decide(
            $organization, $actor, $this->kind(), (int) $data['entity'], $version, $data['fingerprint'], $data['decision'], $this->version(...),
        ));
    }

    private function actor(Request $request, Organization $organization, string $permission): Membership
    {
        $user = $request->user();
        $membership = $request->attributes->get('active_membership');
        abort_unless($user instanceof User && $membership instanceof Membership && $membership->user_id === $user->id
            && $this->access->hasPermission($user, $organization, $permission), 403);

        return $membership;
    }

    /** @param array<string,mixed> $payload */
    private static function respond(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status, ['Cache-Control' => 'private, no-store']);
    }
}
