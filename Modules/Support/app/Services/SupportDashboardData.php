<?php

namespace Modules\Support\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\MemberDirectory;
use App\Contracts\Delivery\ClientProjects;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\TableQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Support\Models\Ticket;
use Modules\Support\Services\Contracts\SupportClientSupport;

/** Props of the support queue (v11 office "support"). */
final class SupportDashboardData
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly MemberDirectory $members,
        private readonly ClientProjects $projects,
    ) {}

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership): array
    {
        $names = $this->members->displayNames($organization->id);
        $projects = [];
        foreach ($this->projects->projects($organization->id) as $project) {
            $projects[$project->id] = ['id' => (string) $project->id, 'name' => $project->name, 'client' => $project->client, 'space' => Str::limit('project-'.(Str::slug($project->code) ?: 'p-'.$project->id), 48, '')];
        }

        $tickets = [];
        $reads = DB::table('ticket_reads')->where('member_id', $membership->id)->pluck('read_at', 'ticket_id');
        $rows = Ticket::where('organization_id', $organization->id)->with('replies')->orderByDesc('updated_at');
        // Preserve saved table URLs, including their server-side filters and page.
        if (request()->filled('table')) {
            $index = DB::table('tickets')->where('organization_id', $organization->id)
                ->select(['id', 'reference', 'subject as title', 'details as body', 'created_at as at'])
                ->selectRaw("case status when 'in_progress' then 'In progress' when 'waiting' then 'Waiting on client' when 'resolved' then 'Resolved' when 'closed' then 'Resolved' else 'Open' end as status");
            TableQuery::label($index, 'project_id', 'project', array_map(static fn ($project) => $project['name'], $projects), 'No project');
            TableQuery::label($index, 'assigned_to', 'owner', $names, 'Unassigned');
            $page = TableQuery::page($index, ['title', 'project', 'status', 'owner', 'at'], ['project', 'status', 'owner'], 'at desc, id desc', ['body', 'reference'], request()->string('open')->toString());
            $rows->whereKey($page['ids']);
        }
        $rows = $rows->get();
        if (isset($page)) {
            $positions = array_flip(array_map('intval', $page['ids']));
            $rows = $rows->sortBy(fn (Ticket $ticket) => $positions[$ticket->id]);
        }
        foreach ($rows as $ticket) {
            $request = SupportClientSupport::request($ticket, $names, true);
            $last = $ticket->replies->where('from_client', true)->last()->created_at ?? $ticket->created_at;
            $tickets[] = [
                'id' => (string) $request->id,
                'projectId' => (string) $request->projectId,
                'owner' => $request->ownerMemberId !== null ? (string) $request->ownerMemberId : '',
                'title' => $request->title,
                'reference' => $request->reference,
                'body' => $request->body,
                'status' => $ticket->status === 'waiting' ? 'Waiting on client' : $request->status,
                'priority' => $ticket->priority, 'unread' => ! $reads->has($ticket->id) || $last->gt($reads->get($ticket->id)),
                'space' => $projects[$ticket->project_id]['space'] ?? null,
                'at' => $request->at,
                'replies' => array_map(static fn ($reply): array => [
                    'id' => (string) $reply->id,
                    'author' => $reply->author,
                    'body' => $reply->body,
                    'at' => $reply->at, 'fromClient' => $reply->fromClient, 'internal' => $reply->internal, 'files' => $reply->files, 'memberId' => $reply->memberId,
                ], $request->replies),
            ];
        }

        $members = [];
        foreach ($names as $id => $name) {
            $members[] = ['id' => (string) $id, 'name' => $name];
        }

        $permissions = $this->access->effectivePermissionCodes($membership);

        return [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
            ],
            'projects' => array_values($projects),
            'members' => $members,
            'tickets' => $tickets, 'ticketState' => $page['state'] ?? null,
            'me' => (string) $membership->id,
            'canManage' => in_array('support.manage', $permissions, true) || in_array('access.manage', $permissions, true),
        ];
    }
}
