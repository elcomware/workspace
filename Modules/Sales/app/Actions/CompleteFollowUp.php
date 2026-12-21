<?php

namespace Modules\Sales\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Sales\Models\FollowUp;

final class CompleteFollowUp
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, FollowUp $followUp, ?string $outcome): FollowUp
    {
        return DB::transaction(function () use ($organization, $actor, $followUp, $outcome): FollowUp {
            $locked = FollowUp::query()
                ->where('organization_id', $organization->id)
                ->whereKey($followUp->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->forceFill([
                'outcome' => $outcome !== null && trim($outcome) !== '' ? trim($outcome) : $locked->outcome,
                'completed_at' => $locked->completed_at ?? now(),
            ])->save();

            $this->audit->record(
                $organization,
                $actor,
                'sales.follow_up.completed',
                'follow_up',
                $locked->id,
                ['opportunity_id' => $locked->opportunity_id],
            );

            return $locked;
        });
    }
}
