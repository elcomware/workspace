<?php

namespace Modules\Portal\Http\Controllers;

use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Sales\ClientContacts;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Portal\Queries\ClientInvitationRegister;
use Modules\Portal\Services\PortalGrantEligibility;
use Modules\Portal\Services\PortalInvitations;

final class ClientInvitationRegisterController
{
    public function index(Request $request, Organization $organization, ClientInvitationRegister $register): Response
    {
        Gate::authorize('viewClientInvitations', $organization);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'state' => ['nullable', 'in:all,pending,accepted,revoked,expired'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000'], 'invitation' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('portal/client-invitations', ['organization' => ['slug' => $organization->slug, 'name' => $organization->name],
            'canIssue' => Gate::allows('issueClientInvitations', $organization), 'canRevoke' => Gate::allows('revokeClientInvitations', $organization),
            'register' => $register->read($organization, trim((string) ($data['search'] ?? '')), $data['state'] ?? 'all', (int) ($data['page'] ?? 1), isset($data['invitation']) ? (int) $data['invitation'] : null)]);
    }

    public function choices(Request $request, Organization $organization, ClientProjects $projects, ClientContacts $contacts, PortalGrantEligibility $eligibility): JsonResponse
    {
        Gate::authorize('viewClientInvitations', $organization);
        Gate::authorize('issueClientInvitations', $organization);
        $data = $request->validate(['kind' => ['required', 'in:project,contact'], 'search' => ['nullable', 'string', 'max:100'], 'project' => ['required_if:kind,contact', 'prohibited_unless:kind,contact', 'integer', 'min:1']]);
        $search = trim((string) ($data['search'] ?? ''));
        $choices = [];
        if ($data['kind'] === 'project') {
            $rows = $projects->invitationChoices($organization->id, $search);
            $accounts = [];
            foreach ($rows as $row) {
                $accounts[$row->id] = $row->accountId;
            }
            $verified = $eligibility->verifiedProjects($organization->id, $accounts);
            foreach ($rows as $row) {
                if (isset($verified[$row->id])) {
                    $choices[] = ['value' => $row->id, 'label' => $row->name, 'detail' => $row->client];
                }
            }
        } else {
            $project = $projects->find($organization->id, (int) $data['project']);
            abort_unless($project !== null && $project->clientAccess && isset($eligibility->verifiedProjects($organization->id, [$project->id => $project->accountId])[$project->id]), 404);
            foreach ($contacts->invitationChoices($organization->id, $project->accountId, $search) as $contact) {
                $choices[] = ['value' => $contact->id, 'label' => $contact->name, 'detail' => $contact->email];
            }
        }

        return response()->json(['choices' => $choices])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Organization $organization, PortalInvitations $invitations): RedirectResponse
    {
        Gate::authorize('viewClientInvitations', $organization);
        Gate::authorize('issueClientInvitations', $organization);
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
        ], canonical: true);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation queued.')]);

        return to_route('access.client-invitations.index', $organization);
    }

    public function revoke(Request $request, Organization $organization, int $invitation, PortalInvitations $invitations): RedirectResponse
    {
        Gate::authorize('viewClientInvitations', $organization);
        Gate::authorize('revokeClientInvitations', $organization);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $invitations->revoke($organization, $actor, $invitation, $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Client invitation cancelled.')]);

        return back();
    }
}
