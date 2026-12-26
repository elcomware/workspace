<?php

namespace Modules\Portal\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Delivery\ClientProject;
use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Delivery\ClientReviews;
use App\Contracts\Finance\ClientInvoices;
use App\Contracts\Sales\ClientContacts;
use App\Contracts\Support\ClientSupport;
use App\Contracts\Support\ConversationMessage;
use App\Contracts\Support\ProjectTickets;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\PeopleDirectory;
use Modules\Portal\Models\PortalAccess;
use Modules\Portal\Models\PortalInvitation;

final class PortalProjectData
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly ClientProjects $projects,
        private readonly ClientContacts $contacts,
        private readonly ClientSupport $support,
        private readonly ClientInvoices $invoices,
        private readonly PortalGrantEligibility $eligibility,
    ) {}

    /** @return array<string, mixed> */
    public function staffOverview(Organization $organization, Membership $membership): array
    {
        $projects = [];
        foreach ($this->projects->projects($organization->id) as $project) {
            $projects[$project->id] = self::project($project) + ['accountId' => (string) $project->accountId];
        }
        $contacts = [];
        foreach ($this->contacts->contacts($organization->id) as $contact) {
            $contacts[$contact->id] = ['id' => (string) $contact->id, 'name' => $contact->name, 'email' => $contact->email, 'accountId' => (string) $contact->accountId];
        }

        $grants = [];
        $rows = PortalAccess::query()
            ->where('organization_id', $organization->id)
            ->with('user')
            ->orderByDesc('id')
            ->get();
        foreach ($rows as $grant) {
            $grants[] = [
                'id' => (string) $grant->id,
                'projectId' => (string) $grant->project_id,
                'lastVisit' => $grant->getAttribute('last_visited_at'),
                'avatar' => $grant->user->avatar_path ? route('portal.staff.avatar', [$organization, $grant, PeopleDirectory::version($grant->user)], false) : null,
                'contact' => $contacts[$grant->contact_id]['name'] ?? 'Client contact',
                'user' => $grant->user->name,
                'email' => $grant->user->email,
                'canApprove' => $grant->can_approve,
                'active' => $grant->isActive(),
                'expires' => $grant->expires_at?->toIso8601String() ?? '',
                'revoked' => $grant->revoked_at?->toIso8601String() ?? '',
                'created' => $grant->created_at->toIso8601String(),
            ];
        }

        $permissions = $this->access->effectivePermissionCodes($membership);
        $canManage = in_array('portal.manage', $permissions, true) || in_array('access.manage', $permissions, true);

        return [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
            ],
            'grants' => $grants,
            'decisions' => app(ClientReviews::class)->decisions($organization->id, array_keys($projects)),
            'open' => app(ProjectTickets::class)->openByProject($organization->id),
            'projects' => array_values($projects),
            'contacts' => array_values($contacts),
            'pendingInvitations' => $canManage ? PortalInvitation::query()
                ->where('organization_id', $organization->id)
                ->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())
                ->orderByDesc('id')->get()->filter(fn (PortalInvitation $invite): bool => $invite->isPending())
                ->map(fn (PortalInvitation $invite): array => [
                    'id' => $invite->id,
                    'projectId' => (string) $invite->project_id,
                    'contact' => $contacts[$invite->contact_id]['name'] ?? $invite->email,
                    'email' => $invite->email,
                    'expiresAt' => $invite->expires_at->toIso8601String(),
                    'canCancelLegacy' => $invite->issuer_permission === 'portal.manage',
                ])->values()->all() : [],
            'canManage' => $canManage,
        ];
    }

    /**
     * Strictly client-safe projection: versions shared for review, the
     * client conversation and the client's requests; never internal
     * forecasts, budgets, risks or internal threads.
     *
     * @return array<string, mixed>
     */
    public function clientProjection(Organization $organization, ClientProject $project, PortalAccess $access, User $user, bool $staffPreview = false, ?string $supportOpen = null, bool $openOnly = false): array
    {
        // The selected project is verified independently of optional navigation.
        abort_unless($this->eligibility->allows($access, $project), 403);
        $available = [['id' => (string) $project->id, 'name' => $project->name, 'client' => $project->client]];
        if (! $staffPreview) {
            $grants = PortalAccess::query()->where('organization_id', $organization->id)->where('user_id', $user->id)
                ->where('project_id', '!=', $project->id)->active()->orderByDesc('id')
                ->limit(PortalGrantEligibility::MAX_PROJECTS)->get();
            $allowed = $grants->keyBy('project_id');
            $projects = $this->projects->sharedProjects($organization->id, array_values($grants->pluck('project_id')->all()));
            $projectAccounts = [];
            foreach ($projects as $other) {
                $projectAccounts[$other->id] = $other->accountId;
            }
            $verified = $this->eligibility->verifiedProjects($organization->id, $projectAccounts);
            $accounts = $this->eligibility->contactAccounts($organization->id, array_values($grants->map(static fn (PortalAccess $grant): int => $grant->contact_id)->unique()->all()));
            foreach ($projects as $other) {
                $grant = $allowed->get($other->id);
                if ($grant instanceof PortalAccess && $this->eligibility->allows($grant, $other, $accounts, $verified)) {
                    $available[] = ['id' => (string) $other->id, 'name' => $other->name, 'client' => $other->client];
                }
            }
        }

        $files = [];
        foreach ($this->projects->sharedVersions($organization->id, $project->id) as $version) {
            $files[] = [
                'id' => (string) $version->id,
                'title' => $version->title,
                'url' => str_starts_with($version->url, 'versions/') ? '/portal/'.$organization->slug.'/projects/'.$project->id.'/'.$version->url : $version->url,
                'description' => $version->description,
                'created' => $version->created,
                'status' => $version->status,
                'comments' => array_map(static fn ($c): array => ['id' => (string) $c->id, 'author' => $c->author, 'body' => $c->body, 'at' => $c->at, 'fromClient' => $c->fromClient], $version->comments),
            ];
        }

        $messages = [];
        foreach ($this->support->conversation($organization->id, $project->id) as $message) {
            $messages[] = [
                'id' => (string) $message->id,
                'author' => $message->fromClient ? $project->client : 'Elcomware',
                'fromClient' => $message->fromClient,
                'body' => $message->body,
                'at' => $message->at,
            ];
        }

        $tickets = [];
        $requests = $staffPreview
            ? $this->support->requests($organization->id, $project->id, $access->id)
            : $this->support->requestSummaries($organization->id, $project->id, $access->id);
        $selectedId = $supportOpen;
        if ($selectedId === '') {
            foreach ($requests as $candidate) {
                if (! $openOnly || $candidate->status !== 'Resolved') {
                    $selectedId = (string) $candidate->id;
                    break;
                }
            }
        }
        foreach ($requests as $request) {
            $page = ! $staffPreview && $selectedId === (string) $request->id
                ? $this->support->visibleReplyPage($organization->id, $project->id, $access->id, $request->id)
                : null;
            $tickets[] = [
                'id' => (string) $request->id,
                'title' => $request->title,
                'reference' => $request->reference,
                'body' => $request->body,
                'status' => $request->status,
                'at' => $request->at,
                'owner' => $request->ownerName,
                'replies' => self::replyRows($organization, $project->id, $request->id, $page['replies'] ?? $request->replies),
                'olderBefore' => $page['olderBefore'] ?? null,
            ];
        }

        return [
            'organization' => ['name' => $organization->name, 'slug' => $organization->slug],
            'project' => self::project($project),
            'projects' => $available,
            'access' => ['canApprove' => $access->can_approve, 'expires' => $access->expires_at?->toIso8601String()],
            'invoices' => $this->invoices->issued($organization->id, $project->accountId, $project->id),
            'updates' => $this->projects->updates($organization->id, $project->id), 'files' => $files,
            'messages' => $messages,
            'tickets' => $tickets,
        ];
    }

    /** @param list<ConversationMessage> $replies
     * @return list<array<string,mixed>>
     */
    public static function replyRows(Organization $organization, int $project, int $ticket, array $replies): array
    {
        return array_map(static fn (ConversationMessage $reply): array => [
            'id' => (string) $reply->id, 'author' => $reply->author, 'body' => $reply->body, 'at' => $reply->at,
            'fromClient' => $reply->fromClient,
            'files' => array_map(fn ($asset) => ['title' => $asset['title'], 'url' => route('portal.client.tickets.assets', [$organization->slug, $project, $ticket, $asset['asset']], false)], $reply->files),
        ], $replies);
    }

    /** @return array<string, mixed> */
    private static function project(ClientProject $project): array
    {
        return [
            'id' => (string) $project->id,
            'code' => $project->code,
            'name' => $project->name,
            'client' => $project->client,
            'owner' => $project->ownerName,
            'due' => $project->due ?? '',
            'stage' => $project->stage,
            'clientAccess' => $project->clientAccess,
            'tasksTotal' => $project->tasksTotal,
            'tasksDone' => $project->tasksDone,
        ];
    }
}
