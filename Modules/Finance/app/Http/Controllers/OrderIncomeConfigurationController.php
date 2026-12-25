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
use Modules\Finance\Services\OrderIncomeConfigurationRegister;
use Modules\Finance\Services\OrderReceivablePolicies;

/** Explicit commercial income configuration, never an invoice, journal or payment endpoint. */
final class OrderIncomeConfigurationController
{
    public function __construct(private readonly AccessControl $access, private readonly OrderIncomeConfigurationRegister $register, private readonly OrderReceivablePolicies $policies) {}

    public function index(Request $request, Organization $organization): JsonResponse
    {
        return $this->respond(function () use ($request, $organization): array {
            $actor = $this->actor($request, $organization, 'finance.manage');
            $data = $this->validate($request, ['entity' => ['required', 'integer', 'min:1'], 'before' => ['nullable', 'integer', 'min:1']]);
            $seller = $this->register->entity($organization, (int) $data['entity']);

            return $this->register->page($organization, $actor, $seller, in_array('access.manage', $this->access->effectivePermissionCodes($actor), true), (int) ($data['before'] ?? 0));
        });
    }

    public function orders(Request $request, Organization $organization): JsonResponse
    {
        return $this->respond(function () use ($request, $organization): array {
            $this->actor($request, $organization, 'finance.manage');
            $data = $this->validate($request, ['entity' => ['required', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:100']]);

            return ['orders' => $this->register->orderChoices($organization, $this->register->entity($organization, (int) $data['entity']), (string) ($data['search'] ?? ''))];
        });
    }

    public function options(Request $request, Organization $organization, int $order): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $order): array {
            $actor = $this->actor($request, $organization, 'finance.manage');
            $data = $this->validate($request, ['entity' => ['required', 'integer', 'min:1'], 'activation' => ['nullable', 'integer', 'min:1'], 'account_search' => ['nullable', 'string', 'max:100'], 'reviewer_search' => ['nullable', 'string', 'max:100']]);

            return $this->register->options($organization, $actor, $this->register->entity($organization, (int) $data['entity']), $order, isset($data['activation']) ? (int) $data['activation'] : null, (string) ($data['account_search'] ?? ''), (string) ($data['reviewer_search'] ?? ''));
        });
    }

    public function store(Request $request, Organization $organization): JsonResponse
    {
        return $this->respond(function () use ($request, $organization): array {
            $actor = $this->actor($request, $organization, 'finance.manage');
            $data = $this->validate($request, ['entity' => ['required', 'integer', 'min:1'], 'order_id' => ['required', 'integer', 'min:1'], 'activation_id' => ['required', 'integer', 'min:1'],
                'receivable_account_id' => ['required', 'integer', 'min:1'], 'revenue_account_id' => ['required', 'integer', 'min:1'], 'tax_account_id' => ['nullable', 'integer', 'min:1'],
                'reviewer_id' => ['required', 'integer', 'min:1'], 'expected_latest' => ['nullable', 'integer', 'min:1'], 'context_fingerprint' => ['required', 'regex:/^[a-f0-9]{64}$/D']]);

            return DB::transaction(function () use ($organization, $actor, $data): array {
                Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
                $seller = $this->register->entity($organization, (int) $data['entity'], true);
                $order = $this->register->resolve($organization, $seller, (int) $data['order_id'], (int) $data['activation_id'], $data['context_fingerprint']);
                $policy = $this->policies->submitForOrder($organization, $actor, $order->orderId, (int) $data['activation_id'], (int) $data['receivable_account_id'], (int) $data['revenue_account_id'], isset($data['tax_account_id']) ? (int) $data['tax_account_id'] : null, (int) $data['reviewer_id'], isset($data['expected_latest']) ? (int) $data['expected_latest'] : null);

                return ['id' => $policy->id];
            });
        }, 201);
    }

    public function review(Request $request, Organization $organization, int $policy): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $policy): array {
            $actor = $this->actor($request, $organization, 'access.manage');
            $data = $this->validate($request, ['entity' => ['required', 'integer', 'min:1']]);
            $entity = $this->register->entity($organization, (int) $data['entity']);
            $protected = $this->policies->review($organization, $actor, $entity->id, $policy);

            return $this->register->protectedReview($organization, $entity, $actor, $protected['policy'], $protected['canApprove']);
        });
    }

    public function decide(Request $request, Organization $organization, int $policy): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $policy): array {
            $actor = $this->actor($request, $organization, 'access.manage');
            $data = $this->validate($request, ['entity' => ['required', 'integer', 'min:1'], 'binding' => ['required', 'regex:/^[a-f0-9]{64}$/D'], 'decision' => ['required', 'in:approved,rejected']]);
            $this->register->explicit($organization, (int) $data['entity'], $policy);

            return ['status' => $this->policies->decide($organization, $actor, (int) $data['entity'], $policy, $data['binding'], $data['decision'])->status];
        });
    }

    public function revoke(Request $request, Organization $organization, int $policy): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $policy): array {
            $actor = $this->actor($request, $organization, 'finance.manage');
            $data = $this->validate($request, ['entity' => ['required', 'integer', 'min:1']]);
            $this->register->explicit($organization, (int) $data['entity'], $policy);
            $this->policies->revoke($organization, $actor, (int) $data['entity'], $policy);

            return ['status' => 'revoked'];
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
