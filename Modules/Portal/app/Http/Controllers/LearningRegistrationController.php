<?php

namespace Modules\Portal\Http\Controllers;

use App\Contracts\Learning\LearningRegistrationPortal;
use App\Contracts\Learning\TrainingCheckoutPortal;
use App\Contracts\Portal\ClientLanding;
use App\Models\Organization;
use App\Models\User;
use App\Support\PublicCommerce;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final readonly class LearningRegistrationController
{
    private const REVIEW = 'learning.training_review';

    public function show(Request $request, string $key, LearningRegistrationPortal $learning, ClientLanding $landing, TrainingCheckoutPortal $checkout): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->hasVerifiedEmail(), 404);
        $offering = $learning->offering($user, $key);
        abort_if($offering === null, 404);
        $seller = config('workspace.training_checkout_enabled') === true ? PublicCommerce::seller() : null;
        $offering['instantCheckout'] = $seller !== null && $checkout->available($seller, $user, $key);
        $response = Inertia::render('portal/learning-registration', ['offering' => $offering, 'projects' => $landing->projects($user->id), 'commerceOrdersUrl' => PublicCommerce::ordersUrl($user), 'buyerEmail' => $user->email, 'buyerName' => $user->name, 'buyerVerifiedAt' => $user->email_verified_at?->toIso8601String()])->toResponse($request);
        $response->headers->add(['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer']);

        return $response;
    }

    public function quote(Request $request, string $key, TrainingCheckoutPortal $checkout): Response
    {
        $user = $request->user();
        $seller = PublicCommerce::seller();
        abort_unless(config('workspace.training_checkout_enabled') === true && $user instanceof User && $user->hasVerifiedEmail() && $seller instanceof Organization, 404);
        $validator = Validator::make($request->only('participantEmail'), ['participantEmail' => ['required', 'email', 'max:254']]);
        if ($validator->fails()) {
            return $this->privateJson(['errors' => $validator->errors()], 422);
        }
        $quote = $checkout->preview($seller, $user, $key, $validator->validated()['participantEmail']);
        if ($quote === null) {
            return $this->privateJson(['message' => __('This training purchase is not available.')], 422);
        }
        $handle = Str::random(48);
        $self = hash_equals($quote->buyerFingerprint, $quote->participantFingerprint);
        $request->session()->put(self::REVIEW, ['handle' => $handle, 'buyer' => $user->id, 'organization' => $seller->id, 'key' => $key, 'intent' => $quote->intentId, 'digest' => $quote->digest, 'self' => $self]);
        $p = $quote->purchase;

        return $this->privateJson(['review' => $handle, 'self' => $self, 'titleEn' => $p->titleEn, 'titleFr' => $p->titleFr, 'net' => $p->net, 'tax' => $p->tax, 'total' => $p->total, 'minorUnits' => $p->minorUnits, 'currency' => $p->currency, 'scopeEn' => $p->scopeEn, 'scopeFr' => $p->scopeFr, 'termsEn' => $p->termsEn, 'termsFr' => $p->termsFr, 'termsVersion' => $p->termsVersion, 'expiresAt' => $quote->expiresAt], 200);
    }

    public function purchase(Request $request, string $key, TrainingCheckoutPortal $checkout): Response
    {
        $user = $request->user();
        $seller = PublicCommerce::seller();
        $review = $request->session()->get(self::REVIEW);
        $handle = $request->input('review');
        if (! $user instanceof User || ! $user->hasVerifiedEmail() || ! $seller instanceof Organization || ! is_array($review) || ! is_string($handle)
            || ! is_string($review['handle'] ?? null) || ! hash_equals($review['handle'], $handle) || ($review['buyer'] ?? null) !== $user->id
            || ($review['organization'] ?? null) !== $seller->id || ($review['key'] ?? null) !== $key || ! is_string($review['intent'] ?? null)
            || ! is_string($review['digest'] ?? null) || $request->input('accepted') !== true) {
            return $this->privateJson(['message' => __('This training purchase is not available.')], 422);
        }
        try {
            $reservation = $checkout->accept($seller, $user, $key, $review['intent'], $review['digest']);
        } catch (ValidationException) {
            $reservation = null;
        }
        if ($reservation === null) {
            return $this->privateJson(['message' => __('This training purchase is not available.')], 422);
        }

        return $this->privateJson(['state' => $reservation->state, 'reference' => $reservation->seatReference, 'claimCode' => ($review['self'] ?? false) === true ? null : $reservation->claimToken, 'expiresAt' => $reservation->expiresAt,
            'next' => route('portal.commerce.payment.show', ['reference' => $reservation->order->reference], false)], 201);
    }

    public function reserve(Request $request, string $key, LearningRegistrationPortal $learning): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->hasVerifiedEmail(), 404);
        $validator = Validator::make($request->only('orderReference', 'participantEmail'), ['orderReference' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9_-]+$/D'], 'participantEmail' => ['required', 'email', 'max:254']]);
        if ($validator->fails()) {
            return $this->privateJson(['errors' => $validator->errors()], 422);
        }
        $valid = $validator->validated();
        $result = $learning->reserve($user, $key, $valid['orderReference'], $valid['participantEmail']);

        return $this->privateJson($result ?? ['message' => __('This training purchase is not available.')], $result === null ? 404 : 201);
    }

    public function claim(Request $request, string $key, LearningRegistrationPortal $learning): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->hasVerifiedEmail(), 404);
        $validator = Validator::make($request->only('reference', 'token'), ['reference' => ['required', 'ulid'], 'token' => ['required', 'regex:/^[a-f0-9]{64}$/D']]);
        if ($validator->fails()) {
            return $this->privateJson(['errors' => $validator->errors()], 422);
        }
        $valid = $validator->validated();
        $result = $learning->claim($user, $key, $valid['reference'], $valid['token']);

        return $this->privateJson($result ?? ['message' => __('This training purchase is not available.')], $result === null ? 404 : 200);
    }

    /** @param array<string,mixed> $data */
    private function privateJson(array $data, int $status): Response
    {
        return response()->json($data, $status)->withHeaders(['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer']);
    }

    public function store(Request $request, string $key, LearningRegistrationPortal $learning): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->hasVerifiedEmail() && $learning->offering($user, $key) !== null, 404);
        abort_unless($learning->request($user, $key), 404);

        return to_route('portal.learning.registration.show', ['key' => $key]);
    }
}
