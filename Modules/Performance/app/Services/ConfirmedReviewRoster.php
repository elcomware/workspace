<?php

namespace Modules\Performance\Services;

use Illuminate\Support\Facades\DB;

/** Reopen the current actor's last confirmation of this exact roster. */
final class ConfirmedReviewRoster
{
    /** @return array{id: int, assignments: list<array{employee_id: int, manager_id: int, peer_id: int, reason: string}>}|null */
    public function latest(int $organizationId, int $actorId, string $fingerprint): ?array
    {
        $proposal = DB::table('review_roster_proposals')
            ->where('organization_id', $organizationId)
            ->where('confirmed_by', $actorId)
            ->where('preview_hash', $fingerprint)
            ->selectRaw('max(id)');

        $entries = DB::table('review_roster_proposal_entries')
            ->where('organization_id', $organizationId)
            ->where('proposal_id', '=', $proposal)
            ->orderBy('employee_id')
            ->get(['proposal_id', 'employee_id', 'manager_id', 'peer_id', 'override_reason']);

        if ($entries->isEmpty()) {
            return null;
        }

        return [
            'id' => (int) $entries->first()->proposal_id,
            'assignments' => array_values($entries->map(static fn (object $entry): array => [
                'employee_id' => (int) $entry->employee_id,
                'manager_id' => (int) $entry->manager_id,
                'peer_id' => (int) $entry->peer_id,
                'reason' => $entry->override_reason ?? '',
            ])->all()),
        ];
    }
}
