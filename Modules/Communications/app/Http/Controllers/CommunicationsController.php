<?php

namespace Modules\Communications\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\Access\RequestPermissionSnapshot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Communications\Actions\MarkConversationRead;
use Modules\Communications\Actions\MarkMailSent;
use Modules\Communications\Actions\MarkNotificationRead;
use Modules\Communications\Actions\PostConversationMessage;
use Modules\Communications\Actions\QueueDocumentMail;
use Modules\Communications\Actions\SendNotification;
use Modules\Communications\Models\Conversation;
use Modules\Communications\Models\MailQueueItem;
use Modules\Communications\Models\Notification;
use Modules\Communications\Services\CommunicationsDashboardData;
use Modules\Communications\Services\InboxTables;

final class CommunicationsController
{
    public function __construct(private readonly AccessControl $access, private readonly RequestPermissionSnapshot $snapshot) {}

    public function index(Request $request, Organization $organization, CommunicationsDashboardData $data, InboxTables $tables): Response
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');
        $codes = $this->snapshot->codes($request, $organization, $membership);
        $canViewConversations = $this->access->allowsPermissionCodes($codes, 'communications.conversations.view');
        $canViewMail = $this->access->allowsPermissionCodes($codes, 'communications.mail.view');
        abort_unless($canViewConversations || $canViewMail, 403);

        $view = $request->string('view', $canViewConversations ? 'inbox' : 'queue')->toString();
        if (! in_array($view, ['inbox', 'threads', 'queue'], true)) {
            $view = $canViewConversations ? 'inbox' : 'queue';
        }
        abort_unless($view === 'queue' ? $canViewMail : $canViewConversations, 403);

        return Inertia::render('communications/index', [
            ...$data->forOrganization($organization, $membership, $codes, $view),
            'view' => $view,
            'canViewConversations' => $canViewConversations,
            'canViewMail' => $canViewMail,
            'threadTable' => $view === 'threads' ? $tables->threads($organization, $request) : null,
            'mailQueueTable' => $view === 'queue' ? $tables->mailQueue($organization, $request) : null,
        ]);
    }

    public function queueMail(Request $request, Organization $organization, QueueDocumentMail $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'communications.manage'), 403);

        $request->validate([
            'version_id' => ['required', 'integer', 'min:1'],
            'recipient' => ['required', 'email', 'max:254'],
            'send_after' => ['nullable', 'date'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'version_id' => $request->integer('version_id'),
            'recipient' => $request->string('recipient')->toString(),
            'send_after' => $request->filled('send_after') ? $request->string('send_after')->toString() : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mail queued for dispatch.']);

        return back();
    }

    public function markSent(Request $request, Organization $organization, MailQueueItem $mailQueueItem, MarkMailSent $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'communications.manage'), 403);
        abort_unless($mailQueueItem->organization_id === $organization->id, 404);

        $request->validate(['provider_ref' => ['nullable', 'string', 'max:160']]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $mailQueueItem, $request->filled('provider_ref') ? $request->string('provider_ref')->toString() : null);

        return back();
    }

    public function storeNotification(Request $request, Organization $organization, SendNotification $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'communications.manage'), 403);

        $request->validate([
            'member_id' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:5000'],
            'link' => ['nullable', 'string', 'max:512'],
        ]);

        $action->handle($organization, [
            'member_id' => $request->integer('member_id'),
            'title' => $request->string('title')->toString(),
            'body' => $request->string('body')->toString(),
            'link' => $request->filled('link') ? $request->string('link')->toString() : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Notification sent.']);

        return back();
    }

    public function readNotification(Request $request, Organization $organization, Notification $notification, MarkNotificationRead $action): RedirectResponse
    {
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $notification);

        return back();
    }

    public function reply(Request $request, Organization $organization, Conversation $conversation, PostConversationMessage $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'communications.manage'), 403);
        abort_unless($conversation->organization_id === $organization->id, 404);

        $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'direction' => ['nullable', 'string', 'in:team,client'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $direction = $request->string('direction', 'team')->toString();
        $action->handle($organization, $actor, $conversation, $direction, $request->string('body')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => $direction === 'client' ? 'Client reply added' : 'Reply added to the shared inbox']);

        return back();
    }

    public function markConversationRead(Request $request, Organization $organization, Conversation $conversation, MarkConversationRead $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'communications.manage'), 403);
        abort_unless($conversation->organization_id === $organization->id, 404);

        $action->handle($organization, $conversation);

        return back();
    }

    public function bulkMarkRead(Request $request, Organization $organization, MarkConversationRead $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'communications.manage'), 403);

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'min:1'],
        ]);

        $conversations = Conversation::query()
            ->where('organization_id', $organization->id)
            ->whereIn('id', $validated['ids'])
            ->get();

        $count = 0;
        foreach ($conversations as $conversation) {
            $count += $action->handle($organization, $conversation);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $count > 0 ? "Marked {$count} message(s) as read." : 'Selected threads are already read.']);

        return back();
    }
}
