<?php

namespace Modules\Finance\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Services\AutomaticCheckoutPolicies;
use Modules\Finance\Services\AutomaticCheckoutPolicyRegister;

/** Review configuration only. No provider transport, invoice, journal or payment mutation. */
final class AutomaticCheckoutPolicyController
{
    private const SOURCE = 'finance.automatic_checkout_source';

    private const REVIEW = 'finance.automatic_checkout_review';

    public function __construct(private readonly AccessControl $access, private readonly AutomaticCheckoutPolicyRegister $register, private readonly AutomaticCheckoutPolicies $policies) {}

    public function index(Request $request, Organization $organization): JsonResponse
    {
        return $this->respond(function () use ($request, $organization): array {
            $actor = $this->actor($request, $organization);
            $data = Validator::make($request->all(), ['entity' => ['required', 'integer', 'min:1'], 'before' => ['nullable', 'integer', 'min:1']])->validate();

            return $this->register->page($organization, $actor, (int) $data['entity'], (int) ($data['before'] ?? 0));
        });
    }

    public function options(Request $request, Organization $organization, int $mapping): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $mapping): array {
            $actor = $this->actor($request, $organization);
            abort_if(config('session.driver') === 'cookie', 503);
            $data = Validator::make($request->all(), ['entity' => ['required', 'integer', 'min:1'], 'reviewer_search' => ['nullable', 'string', 'max:100']])->validate();
            $result = $this->register->options($organization, $actor, (int) $data['entity'], $mapping, (string) ($data['reviewer_search'] ?? ''));
            $handle = Str::random(40);
            $request->session()->put(self::SOURCE, ['organization' => $organization->id, 'actor' => $actor->id, 'entity' => (int) $data['entity'], 'mapping' => $mapping, 'handle' => $handle,
                'order' => $result['source']['id'], 'clearing' => $result['clearing']['id'], 'latest' => $result['latest'], 'starts' => $result['starts'], 'ends' => $result['ends'],
                'reviewers' => array_column($result['reviewers'], 'id'), 'expires' => now()->getTimestamp() + 900]);

            return $result + ['handle' => $handle];
        });
    }

    public function store(Request $request, Organization $organization, int $mapping): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $mapping): array {
            $actor = $this->actor($request, $organization);
            abort_if(config('session.driver') === 'cookie', 503);
            $data = Validator::make($request->all(), ['entity' => ['required', 'integer', 'min:1'], 'handle' => ['required', 'alpha_num:ascii', 'size:40'],
                'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'], 'due_days' => ['required', 'integer', 'between:0,365'], 'locale' => ['required', 'in:en,fr'],
                'reviewer_id' => ['required', 'integer', 'min:1'], 'source_order_id' => ['prohibited'], 'clearing_policy_id' => ['prohibited'], 'expected_latest' => ['prohibited'], 'provider' => ['prohibited'], 'merchant' => ['prohibited'], 'mode' => ['prohibited']])->validate();
            $witness = $request->session()->get(self::SOURCE);
            if (! is_array($witness) || ($witness['organization'] ?? null) !== $organization->id || ($witness['actor'] ?? null) !== $actor->id || ($witness['entity'] ?? null) !== (int) $data['entity'] || ($witness['mapping'] ?? null) !== $mapping
                || ! is_string($witness['handle'] ?? null) || ! hash_equals($witness['handle'], $data['handle']) || ! is_int($witness['expires'] ?? null) || $witness['expires'] <= now()->getTimestamp()
                || ! is_int($witness['order'] ?? null) || ! is_int($witness['clearing'] ?? null) || ! is_string($witness['starts'] ?? null) || ! is_string($witness['ends'] ?? null)
                || $data['from'] < $witness['starts'] || $data['to'] > $witness['ends'] || ! is_array($witness['reviewers'] ?? null) || ! in_array((int) $data['reviewer_id'], $witness['reviewers'], true)) {
                $this->invalid();
            }
            $this->register->entity($organization, (int) $data['entity']);
            $latest = $witness['latest'] ?? null;
            if ($latest !== null && ! is_int($latest)) {
                $this->invalid();
            }
            $policy = $this->policies->submit($organization, $actor, $witness['order'], $mapping, $witness['clearing'], $data['from'], $data['to'], (int) $data['due_days'], $data['locale'], (int) $data['reviewer_id'], $latest);

            return ['id' => $policy->id];
        }, 201);
    }

    public function review(Request $request, Organization $organization, int $policy): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $policy): array {
            $actor = $this->actor($request, $organization);
            abort_if(config('session.driver') === 'cookie', 503);
            $data = Validator::make($request->all(), ['entity' => ['required', 'integer', 'min:1']])->validate();
            $this->register->explicit($organization, (int) $data['entity'], $policy);
            $protected = $this->policies->review($organization, $actor, $policy);
            $handle = Str::random(40);
            $request->session()->put(self::REVIEW, ['organization' => $organization->id, 'actor' => $actor->id, 'entity' => (int) $data['entity'], 'policy' => $policy, 'handle' => $handle, 'binding' => $protected['policy']->binding, 'expires' => now()->getTimestamp() + 900]);

            return $this->register->reviewProjection($organization, $actor, $protected['policy'], $protected['canApprove']) + ['reviewHandle' => $handle];
        });
    }

    public function decide(Request $request, Organization $organization, int $policy): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $policy): array {
            $actor = $this->actor($request, $organization);
            abort_if(config('session.driver') === 'cookie', 503);
            $data = Validator::make($request->all(), ['entity' => ['required', 'integer', 'min:1'], 'review' => ['required', 'alpha_num:ascii', 'size:40'], 'decision' => ['required', 'in:approved,rejected'], 'binding' => ['prohibited']])->validate();
            $this->register->explicit($organization, (int) $data['entity'], $policy);
            $witness = $request->session()->get(self::REVIEW);
            if (! is_array($witness) || ($witness['organization'] ?? null) !== $organization->id || ($witness['actor'] ?? null) !== $actor->id || ($witness['entity'] ?? null) !== (int) $data['entity'] || ($witness['policy'] ?? null) !== $policy || ! is_string($witness['handle'] ?? null)
                || ! hash_equals($witness['handle'], $data['review']) || ! is_string($witness['binding'] ?? null) || ! is_int($witness['expires'] ?? null) || $witness['expires'] <= now()->getTimestamp()) {
                $this->invalid();
            }

            return ['status' => $this->policies->decide($organization, $actor, $policy, $witness['binding'], $data['decision'])->status];
        });
    }

    public function revoke(Request $request, Organization $organization, int $policy): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $policy): array {
            $actor = $this->actor($request, $organization);
            $data = Validator::make($request->all(), ['entity' => ['required', 'integer', 'min:1']])->validate();
            $this->register->explicit($organization, (int) $data['entity'], $policy);
            $this->policies->revoke($organization, $actor, $policy);

            return ['status' => 'revoked'];
        });
    }

    private function actor(Request $request, Organization $org): Membership
    {
        $actor = $request->attributes->get('active_membership');
        abort_unless($actor instanceof Membership && $actor->organization_id === $org->id && $actor->user_id === $request->user()?->id && $this->access->hasPermission($request->user(), $org, 'finance.manage'), 403);

        return $actor;
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['policy' => __('Automatic checkout requires a current independently reviewed seller policy.')]);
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
