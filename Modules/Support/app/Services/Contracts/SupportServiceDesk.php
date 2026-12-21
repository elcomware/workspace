<?php

namespace Modules\Support\Services\Contracts;

use App\Contracts\Support\ServiceDesk;
use App\Contracts\Workspace\PriorityContext;
use App\Contracts\Workspace\PriorityItem;
use App\Contracts\Workspace\Tally;
use Illuminate\Support\Facades\DB;

/** Support's implementation of the core service-desk read model. */
final class SupportServiceDesk implements ServiceDesk
{
    private const CLOSED = ['resolved', 'closed'];

    public function openRequests(int $organizationId): Tally
    {
        $tickets = DB::table('tickets')->where('organization_id', $organizationId);

        return new Tally((clone $tickets)->whereNotIn('status', self::CLOSED)->count(), (clone $tickets)->count());
    }

    public function priorities(PriorityContext $context): array
    {
        if (! $context->can('support.manage')) {
            return [];
        }

        return array_values(DB::table('tickets')
            ->leftJoin('memberships', 'memberships.id', '=', 'tickets.assigned_to')
            ->leftJoin('users', 'users.id', '=', 'memberships.user_id')
            ->where('tickets.organization_id', $context->organizationId)
            ->whereNotIn('tickets.status', self::CLOSED)
            ->get(['tickets.id', 'tickets.subject', 'tickets.status', 'tickets.assigned_to', 'users.name as owner'])
            ->map(fn (object $t) => new PriorityItem(
                key: 'support-'.$t->id,
                group: 'Support',
                icon: 'LifeBuoy',
                title: (string) $t->subject,
                detail: implode(' · ', ['Support', ucfirst(str_replace('_', ' ', (string) $t->status)), $t->assigned_to !== null && (int) $t->assigned_to === $context->memberId ? 'You' : ($t->owner ?? 'Unassigned')]),
                href: $context->url('support', null, ['open' => $t->id]),
                ownerMemberId: $t->assigned_to !== null ? (int) $t->assigned_to : null,
                urgent: $t->status === 'open',
            ))->all());
    }

    public function unread(int $organizationId, int $memberId): int
    {
        return DB::table('tickets as t')->leftJoin('ticket_reads as r', fn ($q) => $q->on('t.id', '=', 'r.ticket_id')->where('r.member_id', $memberId))->where('t.organization_id', $organizationId)->whereNotIn('t.status', self::CLOSED)->where(fn ($q) => $q->whereNull('r.read_at')->orWhereExists(fn ($sub) => $sub->selectRaw('1')->from('ticket_replies as a')->whereColumn('a.ticket_id', 't.id')->where('a.from_client', true)->whereColumn('a.created_at', '>', 'r.read_at')))->count();
    }
}
