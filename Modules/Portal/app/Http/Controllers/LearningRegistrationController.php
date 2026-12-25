<?php

namespace Modules\Portal\Http\Controllers;

use App\Contracts\Learning\LearningRegistrationPortal;
use App\Contracts\Portal\ClientLanding;
use App\Models\User;
use App\Support\PublicCommerce;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function store(Request $request, string $key, LearningRegistrationPortal $learning): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->hasVerifiedEmail() && $learning->offering($user, $key) !== null, 404);
        abort_unless($learning->request($user, $key), 404);

        return to_route('portal.learning.registration.show', ['key' => $key]);
    }
}
