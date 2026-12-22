<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\ReviewRosterProposal;
use Modules\Performance\Services\ReviewRoster;

final class ConfirmReviewRoster
{
    public function __construct(
        private readonly ReviewRoster $roster,
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * @param  list<array{employee_id: int, manager_id: int, peer_id: int, reason: string}>  $assignments
     */
    public function handle(Organization $organization, Membership $actor, string $date, string $scope, ?int $id, bool $descendants, string $fingerprint, ?int $previousId, array $assignments): ReviewRosterProposal
    {
        $currentActor = $this->access->activeMembership($actor->user, $organization);
        if ($currentActor === null || $currentActor->id !== $actor->id) {
            throw new AuthorizationException;
        }
        $permissions = $this->access->effectivePermissionCodes($currentActor);
        if (! in_array('performance.manage', $permissions, true) && ! in_array('access.manage', $permissions, true)) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($organization, $currentActor, $date, $scope, $id, $descendants, $fingerprint, $previousId, $assignments): ReviewRosterProposal {
            // Serialize this actor's confirmations so competing revisions cannot share a predecessor.
            $lockedActor = Membership::query()->where('organization_id', $organization->id)->whereKey($currentActor->id)->lockForUpdate()->firstOrFail();
            if ($lockedActor->status !== 'active') {
                throw new AuthorizationException;
            }
            $preview = $this->roster->preview($organization->id, $date, $scope, $id, $descendants);
            if ($preview === null || ! hash_equals($preview['fingerprint'], $fingerprint)) {
                throw ValidationException::withMessages(['fingerprint' => __('Review roster changed. Refresh the preview.')]);
            }
            $expected = array_column($preview['subjects'], null, 'employee_id');
            $eligible = array_fill_keys(array_column($preview['reviewers'], 'employee_id'), true);
            if ($expected === [] || count($assignments) !== count($expected)) {
                throw ValidationException::withMessages(['assignments' => __('Confirm every colleague in the current roster.')]);
            }

            $entries = [];
            foreach ($assignments as $assignment) {
                $employee = $assignment['employee_id'];
                $manager = $assignment['manager_id'];
                $peer = $assignment['peer_id'];
                $reason = trim($assignment['reason']);
                if (! isset($expected[$employee]) || isset($entries[$employee])) {
                    throw ValidationException::withMessages(['assignments' => __('Confirm every colleague in the current roster.')]);
                }
                if ($manager === $peer || $manager === $employee || $peer === $employee || ! isset($eligible[$manager], $eligible[$peer])) {
                    throw ValidationException::withMessages(['assignments' => __('Choose two different eligible reviewers for each colleague.')]);
                }
                $suggestion = $expected[$employee];
                if ($manager !== $suggestion['manager_id'] && $reason === '') {
                    throw ValidationException::withMessages(['assignments' => __('Explain the manager override.')]);
                }
                $entries[$employee] = [
                    'employee_id' => $employee,
                    'suggested_manager_id' => $suggestion['manager_id'],
                    'manager_source' => $suggestion['manager_source'],
                    'manager_id' => $manager,
                    'peer_id' => $peer,
                    'override_reason' => $reason === '' ? null : $reason,
                ];
            }
            ksort($entries);
            $hash = hash('sha256', json_encode([$fingerprint, $currentActor->id, $previousId, array_values($entries)], JSON_THROW_ON_ERROR));
            $latest = ReviewRosterProposal::query()
                ->where('organization_id', $organization->id)
                ->where('confirmed_by', $currentActor->id)
                ->where('preview_hash', $fingerprint)
                ->orderByDesc('id')->first();
            // The exact request can be safely retried while it remains the latest revision.
            if ($latest !== null && hash_equals($latest->confirmation_hash, $hash)) {
                return $latest;
            }
            if (($latest?->id) !== $previousId) {
                throw ValidationException::withMessages(['previous_id' => __('Review roster changed. Refresh the preview.')]);
            }
            $proposal = ReviewRosterProposal::query()->firstOrCreate([
                'organization_id' => $organization->id,
                'confirmation_hash' => $hash,
            ], [
                'scope' => $scope,
                'subject_id' => $id,
                'as_of' => $date,
                'include_descendants' => $scope === 'unit' && $descendants,
                'preview_hash' => $fingerprint,
                'confirmed_by' => $currentActor->id,
                'previous_id' => $previousId,
            ]);
            if ($proposal->wasRecentlyCreated) {
                foreach (array_chunk(array_values($entries), 100) as $chunk) {
                    DB::table('review_roster_proposal_entries')->insert(array_map(static fn (array $entry): array => $entry + [
                        'organization_id' => $organization->id, 'proposal_id' => $proposal->id,
                    ], $chunk));
                }
                $this->audit->record($organization, $currentActor, 'performance.roster_confirmed', 'review_roster_proposal', $proposal->id, [
                    'scope' => $scope, 'subject_id' => $id, 'as_of' => $date, 'subjects' => count($entries), 'preview_hash' => $fingerprint, 'previous_id' => $previousId,
                ]);
            }

            return $proposal;
        });
    }
}
