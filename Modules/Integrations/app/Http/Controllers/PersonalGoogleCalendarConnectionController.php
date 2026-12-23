<?php

namespace Modules\Integrations\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Modules\Integrations\Services\Google\PersonalCalendarActivation;
use Modules\Integrations\Services\Google\PersonalCalendarConnectionStatus;
use Modules\Integrations\Services\Google\PersonalGoogleCalendarConnections;
use Modules\Integrations\Services\Google\PersonalGoogleCalendarOAuth;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class PersonalGoogleCalendarConnectionController
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'];

    public function __construct(
        private readonly AccessControl $access,
        private readonly PersonalCalendarActivation $activation,
        private readonly PersonalGoogleCalendarConnections $calendar,
        private readonly PersonalCalendarConnectionStatus $status,
    ) {}

    public function status(Request $request, Organization $organization): Response
    {
        try {
            return response()->json($this->status->read($organization, $this->actor($request, $organization)), 200, self::HEADERS);
        } catch (HttpExceptionInterface $failure) {
            return $this->blank($failure->getStatusCode());
        }
    }

    public function connect(Request $request, Organization $organization): Response
    {
        try {
            $this->activation->requireEnabled();
            $actor = $this->actor($request, $organization);
            abort_if(strlen($request->getContent()) > 1024, 413);
            abort_unless(in_array($request->input('confirmed'), [true, 1, '1'], true), 422);
            $url = $this->calendar->start($organization, $actor, $request->session()->getId(), $this->activation->requireEnabled(...));
            // The only external location is the official server-constructed authorization URL. No input return URL.
            $response = $request->headers->has('X-Inertia') ? Inertia::location($url) : new RedirectResponse($url, 303);
            $response->headers->add(self::HEADERS);

            return $response;
        } catch (HttpExceptionInterface $failure) {
            return $this->blank($failure->getStatusCode());
        } catch (Throwable) {
            // Provider credentials and state may be in unexpected exception arguments. Never serialize or report them.
            return $this->blank(503);
        }
    }

    public function callback(Request $request): Response
    {
        // No auth redirect or intended URL: this is a credential-bearing callback.
        // The indexed DB attempt already binds the exact session digest, actor and organization.
        try {
            $this->activation->requireEnabled();
            $user = $request->user();
            $key = 'personal-calendar-oauth-callback:'.hash('sha256', ($user instanceof User ? (string) $user->id : 'guest').'|'.($request->ip() ?? 'unknown'));
            if (! RateLimiter::attempt($key, 20, static fn (): bool => true, 60)) {
                return $this->blank(429);
            }
            abort_unless($user instanceof User && $user->hasVerifiedEmail(), 404);
            $query = $this->callbackQuery($request);
            $result = $this->calendar->completeFromSession(
                $user, $request->session()->getId(), $query['state'], $query['code'], $query['issuer'],
                $this->activation->requireEnabled(...),
            );

            return new RedirectResponse('/work/'.rawurlencode($result['organization']->slug).'/my-work/calendar', 303, self::HEADERS);
        } catch (Throwable) {
            // Uniform blank response: no code, state, provider error, logged exception, or post-login redirect.
            return $this->blank(404);
        }
    }

    public function disconnect(Request $request, Organization $organization): Response
    {
        try {
            $actor = $this->actor($request, $organization);
            abort_unless($this->activation->enabled() || $this->status->read($organization, $actor)['canDisconnect'], 404);
            abort_if(strlen($request->getContent()) > 1024, 413);
            abort_unless(in_array($request->input('confirmed'), [true, 1, '1'], true), 422);
            $this->calendar->disconnect($organization, $actor);

            return response()->json($this->status->read($organization, $actor), 200, self::HEADERS);
        } catch (HttpExceptionInterface $failure) {
            return $this->blank($failure->getStatusCode());
        } catch (Throwable) {
            return $this->blank(503);
        }
    }

    /** Inspect the raw query, so PHP's last-value semantics cannot conceal duplicate or array-shaped OAuth inputs.
     * @return array{state:string,code:string|null,issuer:string|null}
     */
    private function callbackQuery(Request $request): array
    {
        $raw = $request->server('QUERY_STRING');
        abort_unless(is_string($raw) && strlen($raw) <= 16384 && $raw !== ''
            && preg_match('/%(?![0-9a-fA-F]{2})/', $raw) === 0, 404);
        $parts = explode('&', $raw);
        abort_if(count($parts) > 20, 404);
        $values = [];
        foreach ($parts as $part) {
            $pair = explode('=', $part, 2);
            abort_unless(count($pair) === 2, 404);
            $name = urldecode($pair[0]);
            $value = urldecode($pair[1]);
            abort_unless(preg_match('/\A[a-zA-Z0-9_.-]{1,64}\z/', $name) === 1 && ! array_key_exists($name, $values), 404);
            $values[$name] = $value;
        }
        $state = $values['state'] ?? '';
        $code = $values['code'] ?? null;
        $issuer = $values['iss'] ?? null;
        abort_unless(preg_match('/\A[a-f0-9]{64}\z/', $state) === 1
            && ($issuer === null || $issuer === PersonalGoogleCalendarOAuth::ISSUER)
            && ($code === null || preg_match('/\A[!-~]{1,4096}\z/', $code) === 1)
            && ($code === null || ! array_key_exists('error', $values)), 404);

        return compact('state', 'code', 'issuer');
    }

    private function actor(Request $request, Organization $organization): User
    {
        $actor = $request->user();
        $current = $request->attributes->get('active_membership');
        abort_unless($actor instanceof User && $current instanceof Membership && $current->organization_id === $organization->id, 404);
        $fresh = User::query()->find($actor->id);
        abort_unless($fresh instanceof User && $this->access->activeMembership($fresh, $organization)?->id === $current->id, 404);

        return $fresh;
    }

    private function blank(int $status): Response
    {
        return new Response('', $status, self::HEADERS);
    }
}
