<?php

namespace Modules\Finance\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Services\ProviderClearingPolicyVersions;
use Modules\Finance\Services\ProviderClearingRegister;

/** Configuration only; a protected independent review is not payment activation or evidence. */
final class ProviderClearingController
{
    public function __construct(private readonly AccessControl $access, private readonly ProviderClearingRegister $register, private readonly ProviderClearingPolicyVersions $versions) {}

    public function index(Request $request, Organization $organization): JsonResponse
    {
        return $this->respond(function () use ($request, $organization): array {
            $data = $this->validate($request, ['entity' => ['required', 'integer', 'min:1'], 'before' => ['nullable', 'integer', 'min:1']]);
            $actor = $this->actor($request, $organization, 'finance.manage');
            $seller = $this->register->entity($organization, (int) $data['entity']);
            $canReview = in_array('access.manage', $this->access->effectivePermissionCodes($actor), true);

            return $this->register->workspace($organization, $actor, $seller, $canReview, (int) ($data['before'] ?? 0));
        });
    }

    public function options(Request $request, Organization $organization): JsonResponse
    {
        return $this->respond(function () use ($request, $organization): array {
            $data = $this->validate($request, ['entity' => ['required', 'integer', 'min:1'], 'account_search' => ['nullable', 'string', 'max:100'], 'reviewer_search' => ['nullable', 'string', 'max:100']]);
            $actor = $this->actor($request, $organization, 'finance.manage');
            $seller = $this->register->entity($organization, (int) $data['entity']);

            return $this->register->options($organization, $actor, $seller, (string) ($data['account_search'] ?? ''), (string) ($data['reviewer_search'] ?? ''));
        });
    }

    public function store(Request $request, Organization $organization): JsonResponse
    {
        return $this->respond(function () use ($request, $organization): array {
            $data = $this->validate($request, [
                'entity' => ['required', 'integer', 'min:1'], 'clearing_account_id' => ['required', 'integer', 'min:1'], 'receivable_account_id' => ['required', 'integer', 'min:1'],
                'effective_from' => ['required', 'date_format:Y-m-d'], 'effective_to' => ['nullable', 'date_format:Y-m-d'], 'reviewer_id' => ['required', 'integer', 'min:1'],
                'expected_latest' => ['nullable', 'integer', 'min:1'], 'context_fingerprint' => ['required', 'regex:/^[a-f0-9]{64}$/D'],
            ]);
            $actor = $this->actor($request, $organization, 'finance.manage');

            return DB::transaction(function () use ($organization, $actor, $data): array {
                Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
                $seller = $this->register->lockedEntity($organization, (int) $data['entity']);
                $context = $this->register->resolve($organization, $seller, $data['context_fingerprint']);
                $version = $this->versions->submit($organization, $actor, $seller->id, $context, (int) $data['clearing_account_id'], (int) $data['receivable_account_id'],
                    $data['effective_from'], $data['effective_to'] ?? null, (int) $data['reviewer_id'], isset($data['expected_latest']) ? (int) $data['expected_latest'] : null);

                return ['id' => $version->id];
            });
        }, 201);
    }

    public function review(Request $request, Organization $organization, int $version): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $version): array {
            $actor = $this->actor($request, $organization, 'access.manage');
            $data = $this->validate($request, ['entity' => ['required', 'integer', 'min:1']]);
            $protected = $this->versions->review($organization, $actor, (int) $data['entity'], $version);

            return $this->register->protectedReview($protected, $actor);
        });
    }

    public function decide(Request $request, Organization $organization, int $version): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $version): array {
            $actor = $this->actor($request, $organization, 'access.manage');
            $data = $this->validate($request, ['entity' => ['required', 'integer', 'min:1'], 'binding' => ['required', 'regex:/^[a-f0-9]{64}$/D'], 'decision' => ['required', 'in:approved,rejected']]);

            return ['status' => $this->versions->decide($organization, $actor, (int) $data['entity'], $version, $data['binding'], $data['decision'])->status];
        });
    }

    public function revoke(Request $request, Organization $organization, int $version): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $version): array {
            $actor = $this->actor($request, $organization, 'finance.manage');
            $data = $this->validate($request, ['entity' => ['required', 'integer', 'min:1']]);

            return ['status' => $this->versions->revoke($organization, $actor, (int) $data['entity'], $version)->status];
        });
    }

    private function actor(Request $request, Organization $org, string $permission): Membership
    {
        $actor = $request->attributes->get('active_membership');
        abort_unless($actor instanceof Membership && $actor->organization_id === $org->id && $actor->user_id === $request->user()?->id
            && $this->access->hasPermission($request->user(), $org, $permission), 403);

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
