<?php

namespace Modules\Integrations\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Integrations\Services\Google\GoogleDriveConnections;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class GoogleDriveConnectionController
{
    public function __construct(private readonly AccessControl $access, private readonly GoogleDriveConnections $google) {}

    public function status(Request $request, Organization $organization): JsonResponse
    {
        $this->manager($request, $organization);

        return response()->json($this->google->status($organization))->header('Cache-Control', 'private, no-store');
    }

    public function connect(Request $request, Organization $organization): JsonResponse
    {
        $user = $this->manager($request, $organization);

        return response()->json(['authorizationUrl' => $this->google->start($organization, $user, $request->session()->getId())])
            ->header('Cache-Control', 'private, no-store');
    }

    public function callback(Request $request): Response
    {
        $user = $request->user();
        $state = $request->query('state');
        $code = $request->query('code');
        $issuer = $request->query('iss');
        $headers = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'];
        if (! ($user instanceof User) || ! is_string($state)
            || ($issuer !== null && ! is_string($issuer)) || ($code !== null && (! is_string($code) || strlen($code) > 2048))) {
            return new Response('', 404, $headers);
        }
        try {
            $result = $this->google->complete($user, $request->session()->getId(), $state, $code, $issuer);
        } catch (HttpExceptionInterface $failure) {
            // Do not store OAuth query parameters as a post-login redirect, put
            // them in a rendered error page, or send them as a referrer.
            return new Response('', $failure->getStatusCode(), $headers);
        }
        Inertia::flash('toast', [
            'type' => $result['connected'] ? 'success' : 'warning',
            'message' => $result['connected'] ? __('Google Drive connected.') : __('Google Drive setup did not finish.'),
        ]);

        return new RedirectResponse('/work/'.rawurlencode($result['organization']->slug).'/integrations?provider=google', 303, $headers);
    }

    public function disconnect(Request $request, Organization $organization): JsonResponse
    {
        $this->google->disconnect($organization, $this->manager($request, $organization));

        return response()->json($this->google->status($organization))->header('Cache-Control', 'private, no-store');
    }

    private function manager(Request $request, Organization $organization): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->hasPermission($user, $organization, 'integrations.manage'), 403);

        return $user;
    }
}
