<?php

namespace Modules\Integrations\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Integrations\Services\HubSpot\HubSpotConnections;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class HubSpotConnectionController
{
    public function __construct(private readonly AccessControl $access, private readonly HubSpotConnections $hubspot) {}

    public function status(Request $request, Organization $organization): JsonResponse
    {
        $user = $this->manager($request, $organization);

        return response()->json($this->hubspot->status($organization, $user))->header('Cache-Control', 'private, no-store');
    }

    public function connect(Request $request, Organization $organization): JsonResponse
    {
        $user = $this->manager($request, $organization);

        $input = $request->validate(['companyPreview' => ['sometimes', 'boolean']]);

        return response()->json(['authorizationUrl' => $this->hubspot->start($organization, $user, $request->session()->getId(), (bool) ($input['companyPreview'] ?? false))])
            ->header('Cache-Control', 'private, no-store');
    }

    public function callback(Request $request): Response
    {
        $user = $request->user();
        $state = $request->query('state');
        $code = $request->query('code');
        $headers = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'];
        if (! ($user instanceof User) || ! is_string($state)
            || ($code !== null && (! is_string($code) || strlen($code) > 2048))) {
            return new Response('', 404, $headers);
        }
        try {
            $result = $this->hubspot->complete($user, $request->session()->getId(), $state, $code);
        } catch (HttpExceptionInterface $failure) {
            // Do not store OAuth query parameters as a post-login redirect, put
            // them in a rendered error page, or send them as a referrer.
            return new Response('', $failure->getStatusCode(), $headers);
        }
        Inertia::flash('toast', [
            'type' => $result['connected'] ? 'success' : 'warning',
            'message' => $result['connected'] ? __('HubSpot connected.') : __('HubSpot setup did not finish.'),
        ]);

        return new RedirectResponse('/work/'.rawurlencode($result['organization']->slug).'/integrations', 303, $headers);
    }

    public function disconnect(Request $request, Organization $organization): JsonResponse
    {
        $user = $this->manager($request, $organization);
        $this->hubspot->disconnect($organization, $user);

        return response()->json($this->hubspot->status($organization, $user))->header('Cache-Control', 'private, no-store');
    }

    private function manager(Request $request, Organization $organization): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->hasPermission($user, $organization, 'integrations.manage'), 403);

        return $user;
    }
}
