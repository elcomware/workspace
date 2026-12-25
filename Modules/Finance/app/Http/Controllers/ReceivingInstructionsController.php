<?php

namespace Modules\Finance\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Services\ReceivingInstructionVersions;

/** Staff configuration only. Never returns input via a session flash. */
final class ReceivingInstructionsController
{
    public function __construct(private readonly ReceivingInstructionVersions $versions) {}

    public function index(Request $request, Organization $organization): JsonResponse
    {
        return $this->respond(function () use ($request, $organization): array {
            $data = $this->validate($request, ['entity' => ['required', 'integer', 'min:1'], 'before' => ['nullable', 'integer', 'min:1']]);

            return $this->versions->workspace($organization, $this->actor($request), (int) $data['entity'], (int) ($data['before'] ?? 0));
        });
    }

    public function latest(Request $request, Organization $organization): JsonResponse
    {
        return $this->respond(function () use ($request, $organization): array {
            $data = $this->validate($request, ['entity' => ['required', 'integer', 'min:1'], 'region' => ['required', 'regex:/^[A-Z]{2}$/D'], 'method' => ['required', 'in:bank,mobile_money']]);

            return ['latest' => $this->versions->latestId($organization, $this->actor($request), (int) $data['entity'], $data['region'], $data['method'])];
        });
    }

    public function store(Request $request, Organization $organization): JsonResponse
    {
        return $this->respond(function () use ($request, $organization): array {
            $data = $this->validate($request, [
                'entity' => ['required', 'integer', 'min:1'], 'bank_id' => ['required', 'integer', 'min:1'],
                'method' => ['required', 'in:bank,mobile_money'], 'region' => ['required', 'regex:/^[A-Z]{2}$/D'],
                'payee' => ['required', 'string', 'max:100'], 'institution' => ['required', 'string', 'max:100'],
                'destination' => ['required', 'string', 'max:80'], 'routing' => ['nullable', 'string', 'max:20'],
                'effective_from' => ['required', 'date_format:Y-m-d'], 'effective_to' => ['nullable', 'date_format:Y-m-d'],
                'reviewer_id' => ['required', 'integer', 'min:1'], 'expected_latest' => ['nullable', 'integer', 'min:1'],
            ]);
            $data['expected_latest'] = isset($data['expected_latest']) ? (int) $data['expected_latest'] : null;
            $version = $this->versions->submit($organization, $this->actor($request), (int) $data['entity'], $data);

            return ['id' => $version->id];
        }, 201);
    }

    public function review(Request $request, Organization $organization, int $version): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $version): array {
            $data = $this->validate($request, ['entity' => ['required', 'integer', 'min:1']]);

            return $this->versions->review($organization, $this->actor($request), (int) $data['entity'], $version);
        });
    }

    public function decide(Request $request, Organization $organization, int $version): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $version): array {
            $data = $this->validate($request, ['entity' => ['required', 'integer', 'min:1'], 'binding' => ['required', 'regex:/^[a-f0-9]{64}$/D'], 'decision' => ['required', 'in:approved,rejected']]);

            return ['status' => $this->versions->decide($organization, $this->actor($request), (int) $data['entity'], $version, $data['binding'], $data['decision'])->status];
        });
    }

    public function revoke(Request $request, Organization $organization, int $version): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $version): array {
            $data = $this->validate($request, ['entity' => ['required', 'integer', 'min:1']]);

            return ['status' => $this->versions->revoke($organization, $this->actor($request), (int) $data['entity'], $version)->status];
        });
    }

    private function actor(Request $request): Membership
    {
        $actor = $request->attributes->get('active_membership');
        abort_unless($actor instanceof Membership, 403);

        return $actor;
    }

    /** @param array<string,list<string>> $rules
     * @return array<string,mixed>
     */
    private function validate(Request $request, array $rules): array
    {
        return Validator::make($request->all(), $rules)->validate();
    }

    /** @param callable():array<string,mixed> $action */
    private function respond(callable $action, int $status = 200): JsonResponse
    {
        try {
            return response()->json($action(), $status, ['Cache-Control' => 'private, no-store']);
        } catch (ValidationException $error) {
            return response()->json(['errors' => $error->errors()], 422, ['Cache-Control' => 'private, no-store']);
        }
    }
}
