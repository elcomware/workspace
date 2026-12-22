<?php

namespace Modules\Portal\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Portal\Services\PortalInvitations;
use Symfony\Component\HttpFoundation\Response;

final class PortalInvitationController
{
    private const string SESSION_FINGERPRINT = 'portal_pending_invite';

    public function __construct(private readonly AccessControl $access) {}

    public function store(Request $request, Organization $organization, PortalInvitations $invitations): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'portal.manage'), 403);

        $request->validate([
            'project_id' => ['required', 'integer', 'min:1'],
            'contact_id' => ['required', 'integer', 'min:1'],
            'user_id' => ['prohibited'],
            'email' => ['prohibited'],
            'can_approve' => ['sometimes', 'boolean'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $invitations->issue($organization, $actor, [
            'project_id' => $request->integer('project_id'),
            'contact_id' => $request->integer('contact_id'),
            'can_approve' => $request->boolean('can_approve'),
            'expires_at' => $request->filled('expires_at') ? $request->string('expires_at')->toString() : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation queued.')]);

        return back();
    }

    public function revoke(Request $request, Organization $organization, int $invitation, PortalInvitations $invitations): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'portal.manage'), 403);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $invitations->revoke($organization, $actor, $invitation);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Client invitation cancelled.')]);

        return back();
    }

    public function disabledDirectGrant(): never
    {
        abort(404);
    }

    /** No validity signal, no grant and no bearer token in any response. */
    public function link(Request $request, string $token): RedirectResponse
    {
        $request->session()->put(self::SESSION_FINGERPRINT, hash('sha256', $token));

        return to_route('portal.invitation.show')
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function show(Request $request, PortalInvitations $invitations): Response
    {
        /** @var User $recipient */
        $recipient = $request->user();
        $result = $invitations->preview($recipient, $this->fingerprint($request));
        abort_unless($result !== null, 404);

        $response = Inertia::render('portal/invitation', [
            'invitation' => [
                'id' => $result['invite']->id,
                'project' => $result['project']->name,
                'canApprove' => $result['invite']->can_approve,
                'expiresAt' => $result['invite']->expires_at->toIso8601String(),
            ],
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function accept(Request $request, PortalInvitations $invitations): RedirectResponse
    {
        $request->validate(['invitation_id' => ['required', 'integer', 'min:1']]);

        /** @var User $recipient */
        $recipient = $request->user();
        $grant = $invitations->accept($recipient, $this->fingerprint($request), $request->integer('invitation_id'));
        $request->session()->forget(self::SESSION_FINGERPRINT);

        return to_route('portal.client.show', ['organization' => $grant->organization, 'project' => $grant->project_id]);
    }

    private function fingerprint(Request $request): string
    {
        $fingerprint = $request->session()->get(self::SESSION_FINGERPRINT);
        abort_unless(is_string($fingerprint) && preg_match('/\A[a-f0-9]{64}\z/', $fingerprint) === 1, 404);

        return $fingerprint;
    }
}
