<?php

namespace Modules\Support\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\MemberDirectory;
use App\Contracts\Delivery\ClientProjects;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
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
            $projects[$project->id] = ['id' => (string) $project->id, 'name' => $project->name, 'client' => $project->client, 'accountId' => (string) $project->accountId, 'space' => Str::limit('project-'.(Str::slug($project->code) ?: 'p-'.$project->id), 48, '')];
        }

        $tickets = [];
        $native = ! request()->filled('table');
        $rows = Ticket::where('organization_id', $organization->id)->orderByDesc('updated_at')->orderByDesc('id');
        if ($native) {
            $rows->with('latestReply')->withMax(['replies as last_client_reply_at' => fn ($query) => $query->where('from_client', true)], 'created_at');
        } else {
            $rows->with('replies');
        }
        // Preserve saved table URLs, including their server-side filters and page.
        if (request()->filled('table')) {
            $index = DB::table('tickets')->where('organization_id', $organization->id)
                ->select(['id', 'reference', 'subject as title', 'details as body', 'created_at as at'])
                ->selectRaw("case status when 'in_progress' then 'In progress' when 'waiting' then 'Waiting on client' when 'resolved' then 'Resolved' when 'closed' then 'Resolved' else 'Open' end as status");
            TableQuery::label($index, 'project_id', 'project', array_map(static fn ($project) => $project['name'], $projects), 'No project');
            TableQuery::label($index, 'assigned_to', 'owner', $names, 'Unassigned');
            $page = TableQuery::page($index, ['title', 'project', 'status', 'owner', 'at'], ['project', 'status', 'owner'], 'at desc, id desc', ['body', 'reference'], request()->string('open')->toString());
            $rows->whereKey($page['ids']);
        } else {
            $page = $this->inboxPage($organization, $membership, $projects);
            $rows->whereKey($page['ids']);
        }
        $rows = $rows->get();
        $reads = DB::table('ticket_reads')->where('member_id', $membership->id)->whereIn('ticket_id', $rows->modelKeys())->pluck('read_at', 'ticket_id');
        $positions = array_flip(array_map('intval', $page['ids']));
        $rows = $rows->sortBy(fn (Ticket $ticket) => $positions[$ticket->id]);
        $selected = $native ? $page['state']['selected'] : null;
        foreach ($rows as $ticket) {
            $olderBefore = null;
            $lastPublic = null;
            if ($native) {
                if ((string) $ticket->id === $selected) {
                    $olderBefore = app(SupportReplyHistory::class)->load($ticket);
                    $lastPublic = $ticket->replies()->where('internal', false)->reorder()->orderByDesc('created_at')->orderByDesc('id')->first(['id', 'from_client', 'created_at']);
                } else {
                    $ticket->setRelation('replies', new Collection);
                }
            }
            $request = SupportClientSupport::request($ticket, $names, true);
            $last = $native ? Carbon::parse($ticket->getAttribute('last_client_reply_at') ?? $ticket->created_at) : ($ticket->replies->where('from_client', true)->last()->created_at ?? $ticket->created_at);
            $latestReply = $native ? $ticket->latestReply : null;
            $tickets[] = [
                'id' => (string) $request->id,
                'projectId' => (string) $request->projectId,
                'owner' => $request->ownerMemberId !== null ? (string) $request->ownerMemberId : '',
                'title' => $request->title,
                'reference' => $request->reference,
                'body' => $native && (string) $ticket->id !== $selected ? Str::limit($request->body, 180) : $request->body,
                'summary' => $native ? Str::limit($latestReply->body ?? $request->body, 180) : null,
                'summaryAt' => $native ? ($latestReply?->created_at?->toIso8601String() ?? $request->at) : null,
                'status' => $ticket->status === 'waiting' ? 'Waiting on client' : $request->status,
                'priority' => $ticket->priority, 'unread' => ! $reads->has($ticket->id) || $last->gt($reads->get($ticket->id)),
                'space' => $projects[$ticket->project_id]['space'] ?? null,
                'at' => $request->at,
                'lastPublicAt' => $lastPublic?->created_at->toIso8601String(),
                'lastPublicFromClient' => $native ? ($lastPublic->from_client ?? true) : null,
                'olderBefore' => $olderBefore,
                'replies' => SupportReplyHistory::rows($request),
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
            'tickets' => $tickets, 'ticketState' => $page['state'], 'nativeInbox' => $native,
            'me' => (string) $membership->id,
            'canManage' => in_array('support.manage', $permissions, true) || in_array('access.manage', $permissions, true),
        ];
    }

    /**
     * @param  array<int, array{id:string,name:string,client:string,accountId:string,space:string}>  $projects
     * @return array{ids:list<string>,state:array<string,mixed>}
     */
    private function inboxPage(Organization $organization, Membership $membership, array $projects): array
    {
        $request = request();
        $state = $request->string('state', 'Open')->toString();
        $state = in_array($state, ['Open', 'Waiting on client', 'Resolved'], true) ? $state : 'Open';
        $owner = $request->string('assigned', 'Everyone')->toString();
        $owner = in_array($owner, ['Everyone', 'Mine', 'Unassigned'], true) ? $owner : 'Everyone';
        $search = mb_substr(trim($request->string('search')->toString()), 0, 180);
        if ($search === '' && $request->filled('project')) {
            $search = $projects[$request->integer('project')]['name'] ?? '';
        }
        $query = DB::table('tickets')->where('organization_id', $organization->id);
        if ($owner === 'Mine') {
            $query->where('assigned_to', $membership->id);
        } elseif ($owner === 'Unassigned') {
            $query->whereNull('assigned_to');
        }
        if ($search !== '') {
            $lower = mb_strtolower($search);
            $like = '%'.strtr($lower, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $matchingProjects = array_keys(array_filter($projects, static fn (array $project): bool => str_contains(mb_strtolower($project['client'].' '.$project['name']), $lower)));
            $query->where(function (Builder $q) use ($like, $matchingProjects, $organization): void {
                $q->whereRaw("lower(coalesce(reference, '')) like ? escape '!'", [$like])
                    ->orWhereRaw("lower(subject) like ? escape '!'", [$like])
                    ->orWhereRaw("lower(details) like ? escape '!'", [$like])
                    ->orWhereIn('project_id', $matchingProjects)
                    ->orWhereExists(function (Builder $reply) use ($organization, $like): void {
                        $reply->selectRaw('1')->from('ticket_replies')->where('organization_id', $organization->id)
                            ->whereColumn('ticket_replies.ticket_id', 'tickets.id')->whereRaw("lower(body) like ? escape '!'", [$like]);
                    });
            });
        }
        $counts = (clone $query)->select('status')->selectRaw('count(*) as total')->groupBy('status')->pluck('total', 'status');
        $statusCounts = ['Open' => (int) $counts->get('open', 0) + (int) $counts->get('in_progress', 0), 'Waiting on client' => (int) $counts->get('waiting', 0), 'Resolved' => (int) $counts->get('resolved', 0) + (int) $counts->get('closed', 0)];
        // A deep link without an explicit status follows the selected ticket's status.
        $candidate = filter_var($request->string('open')->toString(), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $open = $candidate === false ? '' : (string) $candidate;
        if ($open !== '' && ! $request->filled('state')) {
            $selectedStatus = (clone $query)->where('id', $open)->value('status');
            $state = match ($selectedStatus) {
                'waiting' => 'Waiting on client', 'resolved', 'closed' => 'Resolved', default => $state
            };
        }
        $query->whereIn('status', match ($state) {
            'Waiting on client' => ['waiting'], 'Resolved' => ['resolved', 'closed'], default => ['open', 'in_progress']
        });
        $total = $query->count();
        $size = 10;
        $page = max(1, min(max(1, (int) ceil($total / $size)), $request->integer('page', 1)));
        if ($open !== '') {
            $rank = (clone $query)->select('id')->selectRaw('row_number() over (order by updated_at desc, id desc) as rank_position');
            $position = DB::query()->fromSub($rank, 'ranked')->where('id', $open)->value('rank_position');
            if ($position !== null) {
                $page = 1 + intdiv((int) $position - 1, $size);
            }
        }
        $ids = array_values($query->orderByDesc('updated_at')->orderByDesc('id')->forPage($page, $size)->pluck('id')->map(static fn ($id): string => (string) $id)->all());

        return ['ids' => $ids, 'state' => ['selected' => in_array($open, $ids, true) ? $open : ($ids[0] ?? null), 'page' => $page, 'perPage' => $size, 'total' => $total, 'statusCounts' => $statusCounts, 'status' => $state, 'assigned' => $owner, 'search' => $search]];
    }
}
