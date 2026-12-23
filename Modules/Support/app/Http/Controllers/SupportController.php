<?php

namespace Modules\Support\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\MemberDirectory;
use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Media\MediaAssets;
use App\Contracts\Media\MediaSelections;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Support\Actions\CreateThread;
use Modules\Support\Actions\CreateTicket;
use Modules\Support\Actions\PostMessage;
use Modules\Support\Actions\UpdateTicketStatus;
use Modules\Support\Models\Thread;
use Modules\Support\Models\Ticket;
use Modules\Support\Services\SupportDashboardData;
use Modules\Support\Services\SupportReplyHistory;

final class SupportController
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
    ) {}

    public function index(Request $request, Organization $organization, SupportDashboardData $data): Response
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        return Inertia::render('support/index', $data->forOrganization($organization, $membership));
    }

    public function replyHistory(Request $request, Organization $organization, string $ticket, SupportReplyHistory $history): JsonResponse
    {
        $id = filter_var($ticket, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);
        $record = Ticket::query()->where('organization_id', $organization->id)->whereKey($id)->firstOrFail();
        $before = filter_var($request->query('before'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($before === false, 422);

        return response()->json($history->page($record, $before))->header('Cache-Control', 'private, no-store');
    }

    public function storeThread(Request $request, Organization $organization, CreateThread $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'support.manage'), 403);

        $request->validate([
            'project_id' => ['required', 'integer', 'min:1'],
            'expected_account_id' => ['required_if:visibility,client', 'nullable', 'integer', 'min:1'],
            'subject' => ['required', 'string', 'max:180'],
            'visibility' => ['required', 'string', 'in:internal,client'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'project_id' => $request->integer('project_id'),
            'expected_account_id' => $request->filled('expected_account_id') ? $request->integer('expected_account_id') : null,
            'subject' => $request->string('subject')->toString(),
            'visibility' => $request->string('visibility')->toString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Thread started.']);

        return back();
    }

    public function storeMessage(Request $request, Organization $organization, Thread $thread, PostMessage $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'support.manage'), 403);
        abort_unless($thread->organization_id === $organization->id, 404);

        $request->validate([
            'body' => ['required', 'string', 'max:10000'],
            'attachment_id' => ['nullable', 'integer', 'min:1'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $action->handle($organization, $user, $thread, [
            'body' => $request->string('body')->toString(),
            'attachment_id' => $request->filled('attachment_id') ? $request->integer('attachment_id') : null,
        ]);

        return back();
    }

    public function storeTicket(Request $request, Organization $organization, CreateTicket $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'support.manage'), 403);

        $request->validate([
            'project_id' => ['required', 'integer', 'min:1'],
            'expected_account_id' => ['required', 'integer', 'min:1'],
            'assigned_to' => ['nullable', 'integer', 'min:1'],
            'subject' => ['required', 'string', 'max:200'],
            'details' => ['required', 'string', 'max:10000'],
            'priority' => ['required', 'integer', 'min:1', 'max:5'],
        ]);

        $action->handle($organization, [
            'project_id' => $request->integer('project_id'),
            'expected_account_id' => $request->integer('expected_account_id'),
            'access_id' => null,
            'assigned_to' => $request->filled('assigned_to') ? $request->integer('assigned_to') : null,
            'subject' => $request->string('subject')->toString(),
            'details' => $request->string('details')->toString(),
            'priority' => $request->integer('priority'),
            'respond_by' => null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Ticket opened.']);

        return back();
    }

    public function updateTicketStatus(Request $request, Organization $organization, Ticket $ticket, UpdateTicketStatus $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'support.manage'), 403);
        abort_unless($ticket->organization_id === $organization->id, 404);

        $request->validate(['status' => ['required', 'string', 'in:open,in_progress,waiting,resolved,closed']]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $ticket, $request->string('status')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Request status updated']);

        return back();
    }

    public function assignTicket(Request $request, Organization $organization, Ticket $ticket, MemberDirectory $members): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'support.manage'), 403);
        abort_unless($ticket->organization_id === $organization->id, 404);

        $request->validate(['assigned_to' => ['nullable', 'integer', 'min:1'], 'priority' => 'sometimes|integer|between:1,5']);
        if ($request->has('priority')) {
            $ticket->forceFill(['priority' => $request->integer('priority')])->save();

            return back();
        }
        $owner = $request->filled('assigned_to') ? $request->integer('assigned_to') : null;
        if ($owner !== null && ! array_key_exists($owner, $members->displayNames($organization->id))) {
            throw ValidationException::withMessages(['assigned_to' => 'Assigned colleague must be an active member of this organisation.']);
        }

        $ticket->forceFill(['assigned_to' => $owner])->save();

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $this->audit->record($organization, $actor, 'support.ticket.assigned', 'ticket', $ticket->id, ['assigned_to' => $owner]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Request owner updated']);

        return back();
    }

    public function read(Request $request, Organization $organization, Ticket $ticket): RedirectResponse
    {
        abort_unless($ticket->organization_id === $organization->id && $this->access->hasPermission($request->user(), $organization, 'support.manage'), 403);
        DB::table('ticket_reads')->updateOrInsert(['ticket_id' => $ticket->id, 'member_id' => $request->attributes->get('active_membership')->id], ['read_at' => now()]);

        return back();
    }

    public function replyToTicket(Request $request, Organization $organization, Ticket $ticket, MemberDirectory $members): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'support.manage'), 403);
        abort_unless($ticket->organization_id === $organization->id, 404);

        $request->validate(['body' => ['required', 'string', 'max:1400']]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $author = $members->displayNames($organization->id)[$actor->id] ?? 'Elcomware team';
        $request->validate(['internal' => 'sometimes|boolean', 'resolve' => 'sometimes|boolean', 'files' => 'sometimes|array|max:8', 'files.*' => 'integer']);
        $files = [];
        if ($request->input('files')) {
            $project = app(ClientProjects::class)->find($organization->id, $ticket->project_id);
            abort_unless($project !== null, 404);
            $space = Str::limit('project-'.(Str::slug($project->code) ?: 'p-'.$project->id), 48, '');
            foreach ($request->input('files') as $id) {
                $item = app(MediaSelections::class)->resolve($actor, $space, (int) $id, false);
                if (! $request->boolean('internal') && ! app(MediaAssets::class)->availableForClient($organization->id, $ticket->project_id, $item['asset_id'])) {
                    throw ValidationException::withMessages(['files' => 'This file is internal. Use a team note instead.']);
                }
                $files[] = ['title' => $item['title'], 'asset' => $item['asset_id'], 'url' => $item['url']];
            }
        }
        DB::transaction(function () use ($organization, $actor, $ticket, $request, $files, $author) {
            $ticket->replies()->create(['organization_id' => $organization->id, 'author' => $author, 'member_id' => $actor->id, 'body' => trim($request->string('body')->toString()), 'from_client' => false, 'internal' => $request->boolean('internal'), 'attachments' => $files]);
            if (! $request->boolean('internal')) {
                app(UpdateTicketStatus::class)->handle($organization, $actor, $ticket, $request->boolean('resolve') ? 'resolved' : 'waiting');
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Support reply posted']);

        return back();
    }
}
