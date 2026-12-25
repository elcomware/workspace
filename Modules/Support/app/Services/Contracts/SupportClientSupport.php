<?php

namespace Modules\Support\Services\Contracts;

use App\Contracts\Access\MemberDirectory;
use App\Contracts\Delivery\ClientContextLock;
use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Media\MediaAssets;
use App\Contracts\Support\ClientSupport;
use App\Contracts\Support\ConversationMessage;
use App\Contracts\Support\SupportRequest;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Support\Actions\CreateTicket;
use Modules\Support\Actions\PostMessage;
use Modules\Support\Models\Message;
use Modules\Support\Models\Thread;
use Modules\Support\Models\Ticket;
use Modules\Support\Models\TicketReply;

/** Support's implementation of the client conversation and support requests. */
final class SupportClientSupport implements ClientSupport
{
    public function __construct(
        private readonly MemberDirectory $members,
        private readonly ClientProjects $projects,
        private readonly ClientContextLock $context,
        private readonly CreateTicket $createTicket,
        private readonly PostMessage $postMessage,
    ) {}

    public function confirmsNoProjectClientHistory(int $organizationId, int $projectId): bool
    {
        return ! Thread::query()->where('organization_id', $organizationId)->where('project_id', $projectId)->where('visibility', 'client')->exists()
            && ! Ticket::query()->where('organization_id', $organizationId)->where('project_id', $projectId)->exists();
    }

    public function conversation(int $organizationId, int $projectId): array
    {
        $staff = Membership::query()->where('organization_id', $organizationId)->pluck('user_id')->all();
        $messages = Message::query()
            ->where('organization_id', $organizationId)
            ->whereIn('thread_id', Thread::query()->where('organization_id', $organizationId)->where('project_id', $projectId)->where('visibility', 'client')->select('id'))
            ->with('sender')
            ->orderBy('sent_at')
            ->orderBy('id')
            ->get();

        $rows = [];
        foreach ($messages as $message) {
            $rows[] = new ConversationMessage(
                id: $message->id,
                author: $message->sender->name,
                body: $message->body,
                at: $message->sent_at->toIso8601String(),
                fromClient: ! in_array($message->sender_id, $staff, true),
            );
        }

        return $rows;
    }

    public function postMessage(int $organizationId, int $projectId, int $expectedAccountId, int $userId, string $body): void
    {
        $organization = Organization::query()->findOrFail($organizationId);
        $user = User::query()->findOrFail($userId);
        $isClient = ! Membership::query()->where('organization_id', $organizationId)->where('user_id', $userId)->exists();

        DB::transaction(function () use ($organizationId, $projectId, $expectedAccountId, $organization, $user, $body, $isClient): void {
            abort_unless($this->context->lockClientContext($organizationId, $projectId, $expectedAccountId), 403);
            $thread = Thread::query()
                ->where('organization_id', $organizationId)
                ->where('project_id', $projectId)
                ->where('visibility', 'client')
                ->orderBy('id')
                ->first() ?? Thread::create([
                    'organization_id' => $organizationId,
                    'project_id' => $projectId,
                    'subject' => 'Project conversation',
                    'visibility' => 'client',
                ]);

            $this->postMessage->handle($organization, $user, $thread, ['body' => $body], isClientActor: $isClient);
        });
    }

    public function requests(int $organizationId, int $projectId, ?int $accessId = null): array
    {
        $names = $this->members->displayNames($organizationId);
        $tickets = Ticket::query()
            ->where('organization_id', $organizationId)
            ->where('project_id', $projectId)
            ->when($accessId !== null, fn ($query) => $query->where('access_id', $accessId))->with(['replies' => fn ($q) => $q->where('internal', false)])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $rows = [];
        foreach ($tickets as $ticket) {
            $rows[] = self::request($ticket, $names);
        }

        return $rows;
    }

    public function requestSummaries(int $organizationId, int $projectId, int $accessId): array
    {
        $names = $this->members->displayNames($organizationId);

        return array_values($this->scopedTickets($organizationId, $projectId, $accessId)
            ->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(static fn (Ticket $ticket): SupportRequest => self::request($ticket, $names, includeReplies: false))
            ->all());
    }

    public function latestRequestSummary(int $organizationId, int $projectId, int $accessId): ?array
    {
        $ticket = $this->scopedTickets($organizationId, $projectId, $accessId)->orderByDesc('created_at')->orderByDesc('id')->first(['id', 'subject', 'status', 'updated_at']);

        return $ticket === null ? null : ['id' => $ticket->id, 'title' => $ticket->subject, 'status' => self::label($ticket->status), 'at' => $ticket->updated_at->toIso8601String()];
    }

    public function visibleReplyPage(int $organizationId, int $projectId, int $accessId, int $ticketId, ?int $before = null): ?array
    {
        $ticket = $this->scopedTickets($organizationId, $projectId, $accessId)->whereKey($ticketId)->first();
        if ($ticket === null) {
            return null;
        }

        $query = $this->visibleReplies($organizationId, $ticketId);
        if ($before !== null) {
            $cursor = (clone $query)->whereKey($before)->first();
            if ($cursor === null) {
                return null;
            }
            $at = $cursor->getRawOriginal('created_at');
            $query->where(static fn (Builder $older) => $older->where('created_at', '<', $at)
                ->orWhere(static fn (Builder $same) => $same->where('created_at', $at)->where('id', '<', $cursor->id)));
        }

        $rows = $query->orderByDesc('created_at')->orderByDesc('id')->limit(21)->get();
        $window = $rows->take(20);
        $oldest = $window->last();

        return [
            'replies' => array_values($window->reverse()
                ->map(static fn (TicketReply $reply): ConversationMessage => self::message($ticket, $reply, false))
                ->all()),
            'olderBefore' => $rows->count() > 20 && $oldest !== null ? (string) $oldest->id : null,
        ];
    }

    public function hasVisibleTicketAsset(int $organizationId, int $projectId, int $accessId, int $ticketId, int $assetId): bool
    {
        if (! $this->scopedTickets($organizationId, $projectId, $accessId)->whereKey($ticketId)->exists()) {
            return false;
        }

        foreach ($this->visibleReplies($organizationId, $ticketId)->whereNotNull('attachments')->select(['id', 'attachments'])->lazyById(100) as $reply) {
            foreach ($reply->attachments ?? [] as $attachment) {
                if ((int) $attachment['asset'] === $assetId) {
                    return app(MediaAssets::class)->availableForClient($organizationId, $projectId, $assetId);
                }
            }
        }

        return false;
    }

    /** @return Builder<Ticket> */
    private function scopedTickets(int $organizationId, int $projectId, int $accessId): Builder
    {
        return Ticket::query()->where('organization_id', $organizationId)
            ->where('project_id', $projectId)->where('access_id', $accessId);
    }

    /** @return Builder<TicketReply> */
    private function visibleReplies(int $organizationId, int $ticketId): Builder
    {
        return TicketReply::query()->where('organization_id', $organizationId)
            ->where('ticket_id', $ticketId)->where('internal', false);
    }

    public function openRequest(int $organizationId, int $projectId, int $expectedAccountId, ?int $accessId, string $title, string $body): int
    {
        $organization = Organization::query()->findOrFail($organizationId);
        $owner = $this->projects->find($organizationId, $projectId)?->ownerMemberId;

        return $this->createTicket->handle($organization, [
            'project_id' => $projectId,
            'expected_account_id' => $expectedAccountId,
            'access_id' => $accessId,
            'assigned_to' => $owner,
            'subject' => $title,
            'details' => $body,
            'priority' => 3,
            'respond_by' => null,
        ])->id;
    }

    public function reply(int $organizationId, int $projectId, int $requestId, string $author, string $body, bool $fromClient, ?int $accessId = null): bool
    {
        return DB::transaction(function () use ($organizationId, $projectId, $requestId, $author, $body, $fromClient, $accessId): bool {
            $ticket = Ticket::query()
                ->where('organization_id', $organizationId)
                ->where('project_id', $projectId)
                ->whereKey($requestId)->when($fromClient, fn ($q) => $q->where('access_id', $accessId))
                ->lockForUpdate()
                ->first();
            if (! $ticket instanceof Ticket) {
                return false;
            }

            TicketReply::create([
                'organization_id' => $organizationId,
                'ticket_id' => $ticket->id,
                'author' => $author,
                'from_client' => $fromClient,
                'body' => trim($body),
            ]);

            if ($fromClient && in_array($ticket->status, ['resolved', 'closed', 'waiting'], true)) {
                $ticket->forceFill(['status' => 'open', 'resolved_at' => null])->save();
            }

            return true;
        });
    }

    /**
     * @param  array<int, string>  $names
     */
    public static function request(Ticket $ticket, array $names, bool $staff = false, bool $includeReplies = true): SupportRequest
    {
        $replies = [];
        if ($includeReplies) {
            foreach ($ticket->replies as $reply) {
                if ($staff || ! $reply->internal) {
                    $replies[] = self::message($ticket, $reply, $staff);
                }
            }
        }

        return new SupportRequest(
            id: $ticket->id,
            projectId: $ticket->project_id,
            title: $ticket->subject,
            body: $ticket->details,
            status: self::label($ticket->status),
            at: $ticket->created_at->toIso8601String(),
            ownerMemberId: $ticket->assigned_to,
            ownerName: $ticket->assigned_to !== null ? ($names[$ticket->assigned_to] ?? 'Elcomware team') : 'Elcomware team',
            replies: $replies,
            reference: $ticket->reference,
        );
    }

    private static function message(Ticket $ticket, TicketReply $reply, bool $staff): ConversationMessage
    {
        $files = [];
        foreach ($reply->attachments ?? [] as $a) {
            if ($staff || app(MediaAssets::class)->availableForClient($ticket->organization_id, $ticket->project_id, (int) $a['asset'])) {
                $files[] = ['title' => $a['title'], 'asset' => (int) $a['asset'], 'url' => $staff ? $a['url'] : null];
            }
        }

        return new ConversationMessage($reply->id, $reply->author, $reply->body, $reply->created_at->toIso8601String(), $reply->from_client, (bool) $reply->internal, $files, $staff ? $reply->member_id : null);
    }

    /** @return 'Open'|'In progress'|'Resolved' */
    public static function label(string $status): string
    {
        return match ($status) {
            'in_progress', 'waiting' => 'In progress',
            'resolved', 'closed' => 'Resolved',
            default => 'Open',
        };
    }
}
