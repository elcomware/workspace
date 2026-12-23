<?php

namespace Modules\Portal\Actions;

use App\Contracts\Delivery\ClientProjects;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Portal\Models\ClientDecision;
use Modules\Portal\Models\PortalAccess;
use Modules\Portal\Services\PortalGrantEligibility;

final class RecordClientDecision
{
    public function __construct(private readonly ClientProjects $projects, private readonly PortalGrantEligibility $eligibility) {}

    /**
     * Re-checks portal access expiry, revocation and can_approve at decision
     * time, then records the client's decision (and the review comment on the
     * version) against a version shared for client review.
     *
     * @param  array{decision: string, comment: string|null}  $data
     */
    public function handle(Organization $organization, PortalAccess $access, int $versionId, string $author, array $data): ClientDecision
    {
        return DB::transaction(function () use ($organization, $access, $versionId, $author, $data): ClientDecision {
            $locked = PortalAccess::query()
                ->where('organization_id', $organization->id)
                ->whereKey($access->id)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof PortalAccess || ! $locked->isActive()) {
                abort(403, __('Portal access is missing, expired, or revoked.'));
            }

            $project = $this->projects->find($organization->id, $locked->project_id);
            abort_unless($project !== null && $this->eligibility->allows($locked, $project), 403);

            if (! $locked->can_approve) {
                abort(403, __('Your portal grant does not allow deliverable approvals.'));
            }

            $decision = in_array($data['decision'], ['approved', 'changes_requested'], true) ? $data['decision'] : 'changes_requested';
            $comment = $data['comment'] !== null && trim($data['comment']) !== '' ? trim($data['comment']) : null;

            if (! $this->projects->respond($organization->id, $locked->project_id, $versionId, $author, $comment ?? '', $decision)) {
                throw ValidationException::withMessages(['version' => __('Only versions shared for client review can be decided.')]);
            }

            return ClientDecision::query()->updateOrCreate(
                [
                    'organization_id' => $organization->id,
                    'version_id' => $versionId,
                    'access_id' => $locked->id,
                ],
                [
                    'decision' => $decision,
                    'comment' => $comment,
                    'decided_at' => now(),
                ],
            );
        });
    }
}
