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
use Modules\Finance\Services\OrderRefundReturnRegister;
use Modules\Finance\Services\OrderRefundReturns;

/** Staff-only evidence review; never an instruction to initiate a bank payout. */
final class OrderRefundReturnReviewController
{
    private const SOURCE = 'finance.return_review_source';

    private const REVIEW = 'finance.return_review_decision';

    public function __construct(private readonly AccessControl $access, private readonly OrderRefundReturnRegister $register, private readonly OrderRefundReturns $returns) {}

    public function sources(Request $request, Organization $organization, int $reservation): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $reservation): array {
            $actor = $this->manager($request, $organization);
            $data = Validator::make($request->all(), ['reference' => ['required', 'string', 'max:160'], 'bank_id' => ['prohibited'], 'transaction_id' => ['prohibited']])->validate();
            $sources = $this->register->sources($organization, $actor, $reservation, $data['reference']);
            $keys = [];
            foreach ($sources as &$source) {
                $key = Str::random(40);
                $keys[$key] = ['bank' => $source['bankId'], 'transaction' => $source['transactionId'], 'reviewers' => array_column($source['reviewers'], 'id')];
                unset($source['bankId'], $source['transactionId']);
                $source['key'] = $key;
            }
            unset($source);
            $request->session()->put(self::SOURCE, ['organization' => $organization->id, 'actor' => $actor->id, 'reservation' => $reservation, 'keys' => $keys, 'expires' => now()->getTimestamp() + 900]);

            return ['sources' => $sources];
        });
    }

    public function store(Request $request, Organization $organization, int $reservation): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $reservation): array {
            $actor = $this->manager($request, $organization);
            $data = Validator::make($request->all(), ['source' => ['required', 'alpha_num:ascii', 'size:40'], 'reviewer_id' => ['required', 'integer', 'min:1'],
                'request_id' => ['required', 'uuid:4'], 'payee' => ['required', 'string', 'max:160'], 'evidence' => ['required', 'string', 'max:1000'],
                'bank_id' => ['prohibited'], 'transaction_id' => ['prohibited'], 'amount' => ['prohibited'], 'binding' => ['prohibited'], 'outcome' => ['prohibited']])->validate();
            $witness = $request->session()->get(self::SOURCE);
            if (! is_array($witness) || ($witness['organization'] ?? null) !== $organization->id || ($witness['actor'] ?? null) !== $actor->id || ($witness['reservation'] ?? null) !== $reservation
                || ! is_int($witness['expires'] ?? null) || $witness['expires'] <= now()->getTimestamp() || ! is_array($witness['keys'] ?? null)) {
                $this->invalid();
            }
            $source = $witness['keys'][$data['source']] ?? null;
            if (! is_array($source) || ! is_int($source['bank'] ?? null) || ! is_int($source['transaction'] ?? null) || ! is_array($source['reviewers'] ?? null) || ! in_array((int) $data['reviewer_id'], $source['reviewers'], true)) {
                $this->invalid();
            }
            $review = $this->returns->submit($organization, $actor, $reservation, $source['bank'], $source['transaction'], (int) $data['reviewer_id'], $data['payee'], $data['evidence'], $data['request_id']);

            return ['id' => $review->id];
        }, 201);
    }

    public function review(Request $request, Organization $organization, int $returnReview): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $returnReview): array {
            $actor = $this->manager($request, $organization);
            $review = $this->returns->review($organization, $actor, $returnReview);
            $handle = Str::random(40);
            $request->session()->put(self::REVIEW, ['organization' => $organization->id, 'actor' => $actor->id, 'review' => $returnReview, 'handle' => $handle,
                'binding' => $review['binding'], 'expires' => now()->getTimestamp() + 900]);

            return ['reviewHandle' => $handle, 'amount' => $review['amount'], 'currency' => $review['currency'], 'payee' => $review['payee'], 'evidence' => $review['evidence'],
                'sourceReference' => $review['sourceReference'], 'bookedOn' => $review['bookedOn'],
                'canApprove' => config('finance-refund-review.return_enabled') === true && $review['sourceStillMatches']];
        });
    }

    public function decide(Request $request, Organization $organization, int $returnReview): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $returnReview): array {
            $actor = $this->manager($request, $organization);
            $data = Validator::make($request->all(), ['review' => ['required', 'alpha_num:ascii', 'size:40'], 'outcome' => ['required', 'in:approved,declined'], 'binding' => ['prohibited'], 'amount' => ['prohibited']])->validate();
            $witness = $request->session()->get(self::REVIEW);
            if (! is_array($witness) || ($witness['organization'] ?? null) !== $organization->id || ($witness['actor'] ?? null) !== $actor->id || ($witness['review'] ?? null) !== $returnReview
                || ! is_string($witness['handle'] ?? null) || ! hash_equals($witness['handle'], $data['review']) || ! is_string($witness['binding'] ?? null)
                || ! is_int($witness['expires'] ?? null) || $witness['expires'] <= now()->getTimestamp()) {
                $this->invalid();
            }
            $decision = $this->returns->decide($organization, $actor, $returnReview, $witness['binding'], $data['outcome']);

            return ['outcome' => $decision->outcome];
        });
    }

    private function manager(Request $request, Organization $organization): Membership
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'finance.manage'), 403);
        $actor = $request->attributes->get('active_membership');
        abort_unless($actor instanceof Membership, 403);
        abort_if(config('session.driver') === 'cookie', 503);

        return $actor;
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['refund' => __('Review the independently matched outgoing return and approved refund reservation.')]);
    }

    /** @param callable():array<string,mixed> $action */
    private function respond(callable $action, int $status = 200): JsonResponse
    {
        try {
            return response()->json($action(), $status, ['Cache-Control' => 'private, no-store']);
        } catch (ValidationException $error) {
            // Return errors only; never flash the payee, reference or evidence back into shared props.
            return response()->json(['errors' => $error->errors()], 422, ['Cache-Control' => 'private, no-store']);
        }
    }
}
