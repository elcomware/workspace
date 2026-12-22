<?php

namespace Modules\Support\Services;

use App\Contracts\Support\SupportRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Support\Models\Ticket;
use Modules\Support\Models\TicketReply;
use Modules\Support\Services\Contracts\SupportClientSupport;

/** Staff-only bounded reply windows; never changes read or reply state. */
final class SupportReplyHistory
{
    private const PAGE_SIZE = 25;

    public function load(Ticket $ticket, ?int $before = null): ?string
    {
        $query = TicketReply::query()->where('organization_id', $ticket->organization_id)->where('ticket_id', $ticket->id);
        if ($before !== null) {
            $cursor = (clone $query)->whereKey($before)->firstOrFail();
            $at = $cursor->getRawOriginal('created_at');
            $query->where(static function (Builder $q) use ($cursor, $at): void {
                $q->where('created_at', '<', $at)->orWhere(static fn (Builder $tie) => $tie->where('created_at', '=', $at)->where('id', '<', $cursor->id));
            });
        }
        $rows = $query->orderByDesc('created_at')->orderByDesc('id')->limit(self::PAGE_SIZE + 1)->get();
        $more = $rows->count() > self::PAGE_SIZE;
        $page = $rows->take(self::PAGE_SIZE)->reverse()->values();
        $ticket->setRelation('replies', new Collection($page->all()));

        return $more ? (string) $page->firstOrFail()->id : null;
    }

    /** @return array{replies:list<array<string,mixed>>,olderBefore:?string} */
    public function page(Ticket $ticket, int $before): array
    {
        $olderBefore = $this->load($ticket, $before);

        return ['replies' => self::rows(SupportClientSupport::request($ticket, [], true)), 'olderBefore' => $olderBefore];
    }

    /** @return list<array<string,mixed>> */
    public static function rows(SupportRequest $request): array
    {
        return array_map(static fn ($reply): array => [
            'id' => (string) $reply->id,
            'author' => $reply->author,
            'body' => $reply->body,
            'at' => $reply->at,
            'fromClient' => $reply->fromClient,
            'internal' => $reply->internal,
            'files' => $reply->files,
            'memberId' => $reply->memberId,
        ], $request->replies);
    }
}
