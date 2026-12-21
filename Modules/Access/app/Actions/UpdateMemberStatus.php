<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Access\Services\AuditLogger;

final class UpdateMemberStatus
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Organization $organization, Membership $actor, Membership $target, string $status): Membership
    {
        if ($target->organization_id !== $organization->id) {
            abort(404);
        }

        if ($target->id === $actor->id && $status !== 'active') {
            throw ValidationException::withMessages(['status' => 'You cannot suspend your own active membership.']);
        }

        $previous = $target->status;
        $target->update(['status' => $status]);

        $this->audit->record($organization, $actor, 'member.status_updated', 'membership', $target->id, [
            'from' => $previous,
            'to' => $status,
        ]);

        return $target;
    }
}
