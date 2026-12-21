<?php

namespace Modules\Sales\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Sales\Models\FollowUp;
use Modules\Sales\Models\Opportunity;

final class CreateFollowUp
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param  array{
     *     assigned_to: int,
     *     due_at: string,
     *     subject: string,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, Opportunity $opportunity, array $data): FollowUp
    {
        if ($opportunity->organization_id !== $organization->id) {
            abort(404);
        }

        $assigneeExists = Membership::query()
            ->where('organization_id', $organization->id)
            ->whereKey($data['assigned_to'])
            ->exists();

        if (! $assigneeExists) {
            throw ValidationException::withMessages([
                'assigned_to' => 'Assigned colleague must belong to this organisation.',
            ]);
        }

        return DB::transaction(function () use ($organization, $actor, $opportunity, $data): FollowUp {
            $followUp = FollowUp::create([
                'organization_id' => $organization->id,
                'opportunity_id' => $opportunity->id,
                'assigned_to' => $data['assigned_to'],
                'due_at' => Carbon::parse($data['due_at']),
                'subject' => trim($data['subject']),
                'outcome' => null,
                'completed_at' => null,
            ]);

            $this->audit->record(
                $organization,
                $actor,
                'sales.follow_up.created',
                'follow_up',
                $followUp->id,
                ['opportunity_id' => $opportunity->id, 'subject' => $followUp->subject],
            );

            return $followUp;
        });
    }
}
