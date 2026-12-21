<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\ControlDomain;
use Modules\Delivery\Models\ControlReview;
use Modules\Delivery\Models\ProjectPhase;

final class UpsertControlReview
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param  array{
     *     phase_id: int,
     *     domain_id: int,
     *     status: string,
     *     findings: string|null,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, array $data): ControlReview
    {
        if (! ProjectPhase::query()->where('organization_id', $organization->id)->whereKey($data['phase_id'])->exists()) {
            throw ValidationException::withMessages(['phase_id' => 'Selected phase does not belong to this organisation.']);
        }

        if (! ControlDomain::query()->where('organization_id', $organization->id)->whereKey($data['domain_id'])->exists()) {
            throw ValidationException::withMessages(['domain_id' => 'Selected control domain does not belong to this organisation.']);
        }

        $status = in_array($data['status'], ['pending', 'green', 'amber', 'red'], true) ? $data['status'] : 'pending';

        return DB::transaction(function () use ($organization, $actor, $data, $status): ControlReview {
            $review = ControlReview::query()->updateOrCreate(
                [
                    'organization_id' => $organization->id,
                    'phase_id' => $data['phase_id'],
                    'domain_id' => $data['domain_id'],
                ],
                [
                    'owner_id' => $actor->id,
                    'status' => $status,
                    'findings' => $data['findings'] !== null && trim($data['findings']) !== '' ? trim($data['findings']) : null,
                    'reviewed_at' => $status !== 'pending' ? now() : null,
                ],
            );

            $this->audit->record($organization, $actor, 'delivery.control_review.saved', 'control_review', $review->id, [
                'phase_id' => $review->phase_id,
                'domain_id' => $review->domain_id,
                'status' => $review->status,
            ]);

            return $review;
        });
    }
}
