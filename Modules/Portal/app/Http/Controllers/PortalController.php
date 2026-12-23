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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Portal\Actions\RecordClientDecision;
use Modules\Portal\Actions\RevokePortalAccess;
use Modules\Portal\Models\PortalAccess;
use Modules\Portal\Notifications\SpaceInvitation;
use Modules\Portal\Services\PortalGrantEligibility;
use Modules\Portal\Services\PortalProjectData;
use Modules\Portal\Services\ProjectBranding;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PortalController
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly ClientProjects $projects,
        private readonly ClientSupport $support,
        private readonly PortalGrantEligibility $eligibility,
    ) {}

    public function index(Request $request, Organization $organization, PortalProjectData $data): Response
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'portal.manage'), 403);
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        return Inertia::render('portal/index', $data->staffOverview($organization, $membership));
    }

    public function avatar(Request $request, Organization $organization, int $portalAccess, string $version): StreamedResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'portal.manage'), 403);

        $grant = PortalAccess::query()->where('organization_id', $organization->id)->with('user')->findOrFail($portalAccess);
        $user = $grant->user;
        abort_unless($user->avatar_path && $version === PeopleDirectory::version($user), 404);

        return Storage::disk()->response($user->avatar_path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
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

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Portal access revoked.')]);

        return back();
    }

    public function preview(Request $request, Organization $organization, int $project, PortalProjectData $data, ProjectBranding $branding): Response
    {
        $canManagePortal = $this->access->hasPermission($request->user(), $organization, 'portal.manage');
        abort_unless($canManagePortal || $this->access->hasPermission($request->user(), $organization, 'delivery.manage'), 403);
        $found = $this->projects->find($organization->id, $project);
        abort_unless($found && $found->clientAccess, 404);
        $verified = $this->eligibility->verifiedProjects($organization->id, [$found->id => $found->accountId]);
        if (! isset($verified[$found->id])) {
            return Inertia::render('portal/no-preview');
        }

        $grants = PortalAccess::where('organization_id', $organization->id)->where('project_id', $project)->active()->when($request->filled('grant'), fn ($q) => $q->whereKey($request->integer('grant')))->orderBy('id')->limit(1)->get();
        $accounts = $this->eligibility->contactAccounts($organization->id, array_values($grants->map(static fn (PortalAccess $grant): int => $grant->contact_id)->unique()->all()));
        $grant = $grants->first(fn ($g) => $this->eligibility->allows($g, $found, $accounts, $verified));
        if (! $grant) {
            return Inertia::render('portal/no-preview');
        }
        $grant->load('user');
        $props = $data->clientProjection($organization, $found, $grant, $grant->user, staffPreview: true);
        $props['projects'] = array_values(array_filter($props['projects'], fn ($p) => (int) $p['id'] === $project));

        return Inertia::render('portal/project', $props + [
            'readOnly' => true,
            'branding' => $branding->urls(
                $organization->id,
                $project,
                fn (string $slot): string => route('portal.staff.branding.preview-image', ['organization' => $organization, 'project' => $project, 'slot' => $slot, 'grant' => $grant->id], false),
                $this->membership($request),
            ),
            'staffPreview' => [
                'url' => route('portal.staff.preview', [$organization, $project], false),
                'back' => $canManagePortal
                    ? route('portal.staff.index', [$organization], false)
                    : route('delivery.index', ['organization' => $organization, 'project' => $project, 'tab' => 'client'], false),
                'backToDelivery' => ! $canManagePortal,
                'grant' => (string) $grant->id,
            ],
        ]);
    }

    public function showProject(Request $request, Organization $organization, int $project, PortalProjectData $data, ProjectBranding $branding): Response
    {
        /** @var User $user */
        $user = $request->user();
        [$found, $grant] = $this->resolve($organization, $project, $user);

        $grant->forceFill(['last_visited_at' => now()])->save();
        if ($request->query('view', 'summary') === 'summary') {
            $this->projects->markUpdatesSeen($organization->id, $project);
        }

        return Inertia::render('portal/project', $data->clientProjection(
            $organization, $found, $grant, $user, staffPreview: false,
            supportOpen: $request->query('view') === 'support' ? $request->query->getString('open') : null,
            openOnly: $request->query('filter') === 'open',
        ) + [
            'branding' => $branding->urls($organization->id, $project, fn (string $slot): string => route('portal.client.branding.image', [$organization, $project, $slot], false)),
        ]);
    }

    public function brandingSettings(Request $request, Organization $organization, int $project, ProjectBranding $branding): JsonResponse
    {
        $actor = $this->brandingManager($request, $organization, $project);

        return response()->json($branding->settings($organization->id, $project) + [
            'choices' => $branding->choices($actor, $project),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function updateBranding(Request $request, Organization $organization, int $project, ProjectBranding $branding): JsonResponse
    {
        $actor = $this->brandingManager($request, $organization, $project);
        $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'logo_version_id' => ['present', 'nullable', 'integer', 'min:1'],
            'cover_version_id' => ['present', 'nullable', 'integer', 'min:1'],
        ]);
        $branding->save($organization, $actor, $project, [
            'logo' => $request->filled('logo_version_id') ? $request->integer('logo_version_id') : null,
            'cover' => $request->filled('cover_version_id') ? $request->integer('cover_version_id') : null,
        ], $request->integer('revision'));

        return $this->brandingSettings($request, $organization, $project, $branding);
    }

    public function clientBrandImage(Request $request, Organization $organization, int $project, string $slot, ProjectBranding $branding): HttpResponse
    {
        $this->resolve($organization, $project, $request->user());

        return $branding->image($organization->id, $project, $slot);
    }

    public function previewBrandImage(Request $request, Organization $organization, int $project, string $slot, ProjectBranding $branding): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->access->hasPermission($user, $organization, 'portal.manage') || $this->access->hasPermission($user, $organization, 'delivery.manage'), 403);
        $found = $this->projects->find($organization->id, $project);
        abort_unless($found instanceof ClientProject && $found->clientAccess, 404);
        $grant = PortalAccess::query()->where('organization_id', $organization->id)->where('project_id', $project)->find($request->integer('grant'));
        abort_unless($grant instanceof PortalAccess && $this->eligibility->allows($grant, $found), 404);

        return $branding->image($organization->id, $project, $slot, $this->membership($request));
    }

    private function brandingManager(Request $request, Organization $organization, int $project): Membership
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'portal.manage'), 403);
        abort_unless($this->projects->find($organization->id, $project) instanceof ClientProject, 404);

        return $this->membership($request);
    }

    private function membership(Request $request): Membership
    {
        $actor = $request->attributes->get('active_membership');
        abort_unless($actor instanceof Membership, 404);

        return $actor;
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

        Inertia::flash('toast', ['type' => 'success', 'message' => $request->string('decision')->toString() === 'approved' ? __('Approved') : __('Changes requested')]);

        return back();
    }

    public function storeComment(Request $request, Organization $organization, int $project, int $deliverableVersion): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$found,$grant] = $this->resolve($organization, $project, $user);

        $request->validate(['body' => ['required', 'string', 'max:1400']]);

        abort_unless($this->projects->respond($organization->id, $found->id, $deliverableVersion, $found->client, $request->string('body')->toString()), 404);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Comment posted')]);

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

        $id = $this->support->openRequest($organization->id, $found->id, $found->accountId, $grant->id, $request->string('subject')->toString(), $request->string('details')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Support request opened')]);

        return redirect('/portal/'.$organization->slug.'/projects/'.$found->id.'?view=support&open='.$id)->with('ticket', $id);
    }

    public function ticketAsset(Request $request, Organization $organization, string $project, string $ticket, string $asset, MediaAssets $assets): HttpResponse
    {
        $project = filter_var($project, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $ticket = filter_var($ticket, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $asset = filter_var($asset, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($project === false || $ticket === false || $asset === false, 404);
        [, $grant] = $this->resolve($organization, $project, $request->user());
        abort_unless($this->support->hasVisibleTicketAsset($organization->id, $project, $grant->id, $ticket, $asset), 404);

        return $assets->download($organization->id, $asset);
    }

    public function ticketReplyHistory(Request $request, Organization $organization, string $project, string $ticket): JsonResponse
    {
        $request->headers->set('Accept', 'application/json');
        $project = filter_var($project, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $ticket = filter_var($ticket, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($project === false || $ticket === false, 404);
        [, $grant] = $this->resolve($organization, $project, $request->user());
        $request->validate(['before' => ['required', 'integer', 'min:1']]);
        $page = $this->support->visibleReplyPage($organization->id, $project, $grant->id, $ticket, $request->integer('before'));
        abort_if($page === null, 404);

        return response()->json([
            'replies' => PortalProjectData::replyRows($organization, $project, $ticket, $page['replies']),
            'olderBefore' => $page['olderBefore'],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function storeTicketReply(Request $request, Organization $organization, int $project, int $ticket): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$found,$grant] = $this->resolve($organization, $project, $user);

        $request->validate(['body' => ['required', 'string', 'max:1400']]);

        abort_unless($this->support->reply($organization->id, $found->id, $ticket, $found->client, $request->string('body')->toString(), true, $grant->id), 404);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Support reply posted')]);

        return back();
    }

    public function storeClientMessage(Request $request, Organization $organization, int $project): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$found] = $this->resolve($organization, $project, $user);

        $request->validate(['body' => ['required', 'string', 'max:10000']]);

        $this->support->postMessage($organization->id, $found->id, $found->accountId, $user->id, $request->string('body')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Message added to the team inbox')]);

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

        abort_unless($grant instanceof PortalAccess && $this->eligibility->allows($grant, $project), 403);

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

    public function asset(Request $request, Organization $organization, int $project, int $id, MediaAssets $assets): HttpResponse
    {
        $this->resolve($organization, $project, $request->user());
        $asset = $this->projects->sharedAsset($organization->id, $project, $id);
        abort_unless($asset !== null && $assets->availableForClient($organization->id, $project, $asset), 404);

        return $assets->download($organization->id, $asset);
    }
}
