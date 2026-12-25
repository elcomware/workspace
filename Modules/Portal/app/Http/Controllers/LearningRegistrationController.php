<?php

namespace Modules\Portal\Http\Controllers;

use App\Contracts\Learning\LearningRegistrationPortal;
use App\Contracts\Portal\ClientLanding;
use App\Models\User;
use App\Support\PublicCommerce;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final readonly class LearningRegistrationController
{
    public function show(Request $request, string $key, LearningRegistrationPortal $learning, ClientLanding $landing): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->hasVerifiedEmail(), 404);
        $offering = $learning->offering($user, $key);
        abort_if($offering === null, 404);
        $response = Inertia::render('portal/learning-registration', ['offering' => $offering, 'projects' => $landing->projects($user->id), 'commerceOrdersUrl' => PublicCommerce::ordersUrl($user)])->toResponse($request);
        $response->headers->add(['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer']);

        return $response;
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
