<?php

namespace Modules\Finance\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\Approvals;
use App\Contracts\Finance\OrderAccessHolds;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Finance\Services\OrderDisputeCases;
use Modules\Finance\Services\OrderDisputeRegister;
use Modules\Finance\Services\OrderDisputeReleaseRegister;
use Symfony\Component\HttpFoundation\Response;

final class OrderDisputeReviewController
{
    private const REVIEW_KEY = 'finance.dispute_review';

    private const RELEASE_REVIEW_KEY = 'finance.dispute_release_review';

    public function __construct(private readonly AccessControl $access, private readonly Approvals $approvals, private readonly OrderDisputeRegister $register, private readonly OrderDisputeCases $cases, private readonly OrderAccessHolds $holds, private readonly OrderDisputeReleaseRegister $releases) {}

    public function index(Request $request, Organization $organization): Response
    {
        $actor = $this->manager($request, $organization);
        $request->validate(['open' => ['nullable', 'integer', 'min:1'], 'table' => ['nullable', 'string', 'max:8000']]);
        $table = json_decode($request->string('table')->toString(), true, 8);
        if (is_array($table)) {
            $table['perPage'] = max(1, min(50, (int) ($table['perPage'] ?? 10)));
            $request->merge(['table' => json_encode($table, JSON_THROW_ON_ERROR)]);
        }
        $response = Inertia::render('finance/order-disputes', [
            'organization' => ['slug' => $organization->slug, 'name' => $organization->name],
            ...$this->register->page($organization, $actor, $this->access->hasPermission($request->user(), $organization, 'access.manage'), $request->filled('open') ? $request->integer('open') : null),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function orders(Request $request, Organization $organization): JsonResponse
    {
        return $this->respond(function () use ($request, $organization): array {
            $this->manager($request, $organization);
            $data = $this->validate($request, ['search' => ['nullable', 'string', 'max:100']]);

            return ['orders' => $this->register->choices($organization, (string) ($data['search'] ?? ''))];
        });
    }

    public function options(Request $request, Organization $organization, int $order): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $order): array {
            $actor = $this->manager($request, $organization);

            return $this->register->selectedOrder($organization, $order) + ['reviewers' => $this->approvals->configurationReviewers($organization->id, $actor->user_id, $actor->user_id)];
        });
    }

    public function store(Request $request, Organization $organization): JsonResponse
    {
        return $this->respond(function () use ($request, $organization): array {
            $actor = $this->manager($request, $organization);
            $data = $this->validate($request, ['order_id' => ['required', 'integer', 'min:1'], 'reviewer_id' => ['required', 'integer', 'min:1'],
                'request_id' => ['required', 'uuid:4'], 'reason' => ['required', 'in:source_discrepancy,possible_duplicate,contested_payment,other'],
                'amount' => ['prohibited'], 'kind' => ['prohibited']]);
            $case = $this->cases->submit($organization, $actor, (int) $data['order_id'], (int) $data['reviewer_id'], $data['request_id'], 'dispute', $data['reason']);

            return ['id' => $case->id];
        }, 201);
    }

    public function review(Request $request, Organization $organization, int $case): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $case): array {
            $actor = $this->manager($request, $organization);
            abort_if(config('session.driver') === 'cookie', 503);
            $record = $this->cases->review($organization, $actor, $case);
            $handle = Str::random(40);
            $request->session()->put(self::REVIEW_KEY, ['organization' => $organization->id, 'reviewer' => $actor->id, 'case' => $case, 'handle' => $handle,
                'binding' => $record->binding, 'expires' => now()->getTimestamp() + 900]);

            return ['reviewHandle' => $handle, 'reason' => $record->reason_code, 'observedState' => $record->observed_billing_state,
                'observedReceived' => $record->observed_verified_received, 'total' => $record->order_total, 'currency' => $record->currency,
                'minorUnits' => $record->minor_units, 'activeHolds' => $this->holds->active($organization->id, $record->order_id)?->activeCount];
        });
    }

    public function decide(Request $request, Organization $organization, int $case): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $case): array {
            $actor = $this->manager($request, $organization);
            abort_if(config('session.driver') === 'cookie', 503);
            $data = $this->validate($request, ['review' => ['required', 'alpha_num:ascii', 'size:40'], 'outcome' => ['required', 'in:continue_hold,dismiss']]);
            $witness = $request->session()->get(self::REVIEW_KEY);
            if (! is_array($witness) || ($witness['organization'] ?? null) !== $organization->id || ($witness['reviewer'] ?? null) !== $actor->id
                || ($witness['case'] ?? null) !== $case || ! is_string($witness['handle'] ?? null) || ! hash_equals($witness['handle'], $data['review'])
                || ! is_string($witness['binding'] ?? null) || ! is_int($witness['expires'] ?? null) || $witness['expires'] <= now()->getTimestamp()) {
                throw ValidationException::withMessages(['review' => __('commerce-dispute.unavailable')]);
            }
            $decision = $this->cases->decide($organization, $actor, $case, $witness['binding'], $data['outcome']);

            return ['outcome' => $decision->outcome];
        });
    }

    public function releaseOptions(Request $request, Organization $organization, int $case): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $case): array {
            $actor = $this->manager($request, $organization);

            return ['reviewers' => $this->releases->reviewers($organization, $actor, $case)];
        });
    }

    public function releaseStore(Request $request, Organization $organization, int $case): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $case): array {
            $actor = $this->manager($request, $organization);
            $data = $this->validate($request, ['request_id' => ['required', 'uuid:4'], 'reviewer_id' => ['required', 'integer', 'min:1'],
                'reason' => ['required', 'in:evidence_reconciled,dispute_resolved,duplicate_resolved'], 'amount' => ['prohibited'], 'outcome' => ['prohibited']]);

            return DB::transaction(function () use ($organization, $actor, $case, $data): array {
                $this->releases->reviewers($organization, $actor, $case);
                $release = $this->cases->requestRelease($organization, $actor, $case, (int) $data['reviewer_id'], $data['request_id'], $data['reason']);

                return ['id' => $release->id];
            });
        }, 201);
    }

    public function releaseReview(Request $request, Organization $organization, int $release): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $release): array {
            $actor = $this->manager($request, $organization);
            abort_if(config('session.driver') === 'cookie', 503);
            $record = $this->cases->reviewRelease($organization, $actor, $release);
            $handle = Str::random(40);
            $request->session()->put(self::RELEASE_REVIEW_KEY, ['organization' => $organization->id, 'reviewer' => $actor->id, 'release' => $record->id,
                'handle' => $handle, 'binding' => $record->binding, 'expires' => now()->getTimestamp() + 900]);

            return ['reviewHandle' => $handle, 'reason' => $record->reason_code, 'observedState' => $record->observed_billing_state,
                'observedReceived' => $record->observed_verified_received, 'observedRemaining' => $record->observed_remaining,
                'expires' => $record->expires_at->toISOString(), 'canApprove' => $this->releases->available($organization, $record->case_id)];
        });
    }

    public function releaseDecide(Request $request, Organization $organization, int $release): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $release): array {
            $actor = $this->manager($request, $organization);
            abort_if(config('session.driver') === 'cookie', 503);
            $data = $this->validate($request, ['review' => ['required', 'alpha_num:ascii', 'size:40'], 'outcome' => ['required', 'in:approved,rejected'], 'amount' => ['prohibited']]);
            $witness = $request->session()->get(self::RELEASE_REVIEW_KEY);
            if (! is_array($witness) || ($witness['organization'] ?? null) !== $organization->id || ($witness['reviewer'] ?? null) !== $actor->id
                || ($witness['release'] ?? null) !== $release || ! is_string($witness['handle'] ?? null) || ! hash_equals($witness['handle'], $data['review'])
                || ! is_string($witness['binding'] ?? null) || ! is_int($witness['expires'] ?? null) || $witness['expires'] <= now()->getTimestamp()) {
                throw ValidationException::withMessages(['review' => __('commerce-dispute.unavailable')]);
            }
            $decision = $this->cases->decideRelease($organization, $actor, $release, $witness['binding'], $data['outcome']);

            return ['outcome' => $decision->outcome];
        });
    }

    private function manager(Request $request, Organization $organization): Membership
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'finance.manage'), 403);
        $actor = $request->attributes->get('active_membership');
        abort_unless($actor instanceof Membership, 403);

        return $actor;
    }

    /**
     * @param  array<string,list<string>>  $rules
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
