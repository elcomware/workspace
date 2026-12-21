<?php

namespace Modules\Support\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Support\Models\Ticket;

final class UpdateTicketStatus
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, Ticket $ticket, string $status): Ticket
    {
        return DB::transaction(function () use ($organization, $actor, $ticket, $status): Ticket {
            $locked = Ticket::query()
                ->where('organization_id', $organization->id)
                ->whereKey($ticket->id)
                ->lockForUpdate()
                ->firstOrFail();

            $normalized = in_array($status, ['open', 'in_progress', 'waiting', 'resolved', 'closed'], true) ? $status : 'open';
            $isResolved = in_array($normalized, ['resolved', 'closed'], true);

            $locked->forceFill([
                'status' => $normalized,
                'resolved_at' => $isResolved ? ($locked->resolved_at ?? now()) : null,
            ])->save();

            $this->audit->record($organization, $actor, 'support.ticket.status_changed', 'ticket', $locked->id, [
                'status' => $normalized,
            ]);

            return $locked;
        });
    }
}
