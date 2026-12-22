<?php

namespace Modules\Portal\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Delivery\ClientProject;
use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Media\MediaAssets;
use App\Contracts\Support\ClientSupport;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\PeopleDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Portal\Actions\GrantPortalAccess;
use Modules\Portal\Actions\RecordClientDecision;
use Modules\Portal\Actions\RevokePortalAccess;
use Modules\Portal\Models\PortalAccess;
use Modules\Portal\Notifications\SpaceInvitation;
use Modules\Portal\Services\PortalProjectData;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PortalController
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly ClientProjects $projects,
        private readonly ClientSupport $support,
    ) {}

    public function index(Request $request, Organization $organization, PortalProjectData $data): Response
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        return Inertia::render('portal/index', $data->staffOverview($organization, $membership));
    }

    public function storeGrant(Request $request, Organization $organization, GrantPortalAccess $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'portal.manage'), 403);

        $request->validate([
            'project_id' => ['required', 'integer', 'min:1'],
            'contact_id' => ['required', 'integer', 'min:1'],
            'user_id' => ['required', 'integer', 'min:1'],
            'can_approve' => ['sometimes', 'boolean'],
            'expires_at' => ['nullable', 'date'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $grant = $action->handle($organization, $actor, [
            'project_id' => $request->integer('project_id'),
            'contact_id' => $request->integer('contact_id'),
            'user_id' => $request->integer('user_id'),
            'can_approve' => $request->boolean('can_approve'),
            'expires_at' => $request->filled('expires_at') ? $request->string('expires_at')->toString() : null,
        ]);

        if ($request->boolean('invite')) {
            $grant->user->notify(new SpaceInvitation($grant->id, $organization->id, $organization->name));
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $request->boolean('invite') ? __('Invitation queued.') : 'Portal access granted.']);

        return back();
    }

    public function avatar(Organization $organization, PortalAccess $portalAccess, string $version): StreamedResponse
    {
        abort_unless($organization->id === $portalAccess->organization_id, 404);
        $user = $portalAccess->user;
        abort_unless($user->avatar_path && $version === PeopleDirectory::version($user), 404);

        return Storage::disk()->response($user->avatar_path, null, ['Cache-Control' => 'private, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function manage(Request $request, Organization $organization, PortalAccess $portalAccess, AuditTrail $audit): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'portal.manage'), 403);
        abort_unless($portalAccess->organization_id === $organization->id && $portalAccess->isActive(), 404);
        $request->validate(['action' => 'required|in:resend,role', 'can_approve' => 'required_if:action,role|boolean']);
        $resend = $request->input('action') === 'resend';
        if ($resend) {
            $portalAccess->user->notify(new SpaceInvitation($portalAccess->id, $organization->id, $organization->name));
        } else {
            $portalAccess->update(['can_approve' => $request->boolean('can_approve')]);
        }
        $audit->record($organization, $request->attributes->get('active_membership'), $resend ? 'portal.access.resent' : 'portal.access.role', 'portal_access', $portalAccess->id, ['can_approve' => $portalAccess->can_approve]);
        Inertia::flash('toast', ['type' => 'success', 'message' => $resend ? __('Invitation queued.') : 'Role updated.']);

        return back();
    }

    public function revokeGrant(Request $request, Organization $organization, PortalAccess $portalAccess, RevokePortalAccess $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'portal.manage'), 403);
        abort_unless($portalAccess->organization_id === $organization->id, 404);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $portalAccess);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Portal access revoked.']);

        return back();
    }

    public function preview(Request $request, Organization $organization, int $project, PortalProjectData $data): Response
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'portal.manage') || $this->access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);
        $found = $this->projects->find($organization->id, $project);
        abort_unless($found && $found->clientAccess, 404);
        $grant = PortalAccess::where('organization_id', $organization->id)->where('project_id', $project)->when($request->filled('grant'), fn ($q) => $q->whereKey($request->integer('grant')))->get()->first(fn ($g) => $g->isActive());
        if (! $grant) {
            return Inertia::render('portal/no-preview');
        }
        $props = $data->clientProjection($organization, $found, $grant, $grant->user);
        $props['projects'] = array_values(array_filter($props['projects'], fn ($p) => (int) $p['id'] === $project));

        return Inertia::render('portal/project', $props + ['readOnly' => true]);
    }

    public function showProject(Request $request, Organization $organization, int $project, PortalProjectData $data): Response
    {
        /** @var User $user */
        $user = $request->user();
        [$found, $grant] = $this->resolve($organization, $project, $user);

        $grant->forceFill(['last_visited_at' => now()])->save();
        if ($request->query('view', 'summary') === 'summary') {
            $this->projects->markUpdatesSeen($organization->id, $project);
        }

        return Inertia::render('portal/project', $data->clientProjection($organization, $found, $grant, $user));
    }

    public function decide(Request $request, Organization $organization, int $project, int $deliverableVersion, RecordClientDecision $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$found, $grant] = $this->resolve($organization, $project, $user);

        $request->validate([
            'decision' => ['required', 'string', 'in:approved,changes_requested'],
            'comment' => ['required_if:decision,changes_requested', 'nullable', 'string', 'max:5000'],
        ]);

        $action->handle($organization, $grant, $deliverableVersion, $found->client, [
            'decision' => $request->string('decision')->toString(),
            'comment' => $request->filled('comment') ? $request->string('comment')->toString() : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $request->string('decision')->toString() === 'approved' ? 'Approved' : 'Changes requested']);

        return back();
    }

    public function storeComment(Request $request, Organization $organization, int $project, int $deliverableVersion): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$found,$grant] = $this->resolve($organization, $project, $user);

        $request->validate(['body' => ['required', 'string', 'max:1400']]);

        abort_unless($this->projects->respond($organization->id, $found->id, $deliverableVersion, $found->client, $request->string('body')->toString()), 404);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Comment posted']);

        return back();
    }

    public function storeClientTicket(Request $request, Organization $organization, int $project): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$found, $grant] = $this->resolve($organization, $project, $user);

        $request->validate([
            'subject' => ['required', 'string', 'max:200'],
            'details' => ['required', 'string', 'max:10000'],
        ]);

        $id = $this->support->openRequest($organization->id, $found->id, $grant->id, $request->string('subject')->toString(), $request->string('details')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Support request opened']);

        return redirect('/portal/'.$organization->slug.'/projects/'.$found->id.'?view=support&open='.$id)->with('ticket', $id);
    }

    public function ticketAsset(Request $request, Organization $organization, int $project, int $ticket, int $asset, MediaAssets $assets): \Symfony\Component\HttpFoundation\Response
    {
        [, $grant] = $this->resolve($organization, $project, $request->user());
        foreach ($this->support->requests($organization->id, $project, $grant->id) as $t) {
            if ($t->id === $ticket) {
                foreach ($t->replies as $r) {
                    if (in_array($asset, array_column($r->files, 'asset'), true)) {
                        return $assets->download($organization->id, $asset);
                    }
                }
            }
        }
        abort(404);
    }

    public function storeTicketReply(Request $request, Organization $organization, int $project, int $ticket): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$found,$grant] = $this->resolve($organization, $project, $user);

        $request->validate(['body' => ['required', 'string', 'max:1400']]);

        abort_unless($this->support->reply($organization->id, $found->id, $ticket, $found->client, $request->string('body')->toString(), true, $grant->id), 404);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Support reply posted']);

        return back();
    }

    public function storeClientMessage(Request $request, Organization $organization, int $project): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$found] = $this->resolve($organization, $project, $user);

        $request->validate(['body' => ['required', 'string', 'max:10000']]);

        $this->support->postMessage($organization->id, $found->id, $user->id, $request->string('body')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Message added to the team inbox']);

        return back();
    }

    /** @return array{0: ClientProject, 1: PortalAccess} */
    private function resolve(Organization $organization, int $projectId, User $user): array
    {
        $project = $this->projects->find($organization->id, $projectId);
        abort_unless($project instanceof ClientProject, 404);

        $grant = PortalAccess::query()
            ->where('organization_id', $organization->id)
            ->where('project_id', $project->id)
            ->where('user_id', $user->id)
            ->first();

        abort_unless($project->clientAccess && $grant instanceof PortalAccess && $grant->isActive(), 403);

        return [$project, $grant];
    }

    public function decideUpdate(Request $request, Organization $organization, int $project, string $kind, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        [, $grant] = $this->resolve($organization, $project, $user);
        abort_unless($grant->can_approve, 403);
        $request->validate(['revision' => 'required|integer|min:1', 'decision' => 'required|in:approved,changes_requested', 'comment' => 'required_if:decision,changes_requested|nullable|string|max:2000']);
        $this->projects->decideUpdate($organization->id, $project, $kind, $id, $request->integer('revision'), $request->input('decision') === 'approved', (string) $request->input('comment'), $user->id);

        return back();
    }

    public function asset(Request $request, Organization $organization, int $project, int $id, MediaAssets $assets): \Symfony\Component\HttpFoundation\Response
    {
        $this->resolve($organization, $project, $request->user());
        $asset = $this->projects->sharedAsset($organization->id, $project, $id);
        abort_unless($asset !== null && $assets->availableForClient($organization->id, $project, $asset), 404);

        return $assets->download($organization->id, $asset);
    }
}
