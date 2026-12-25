<?php

namespace Modules\Learning\Services;

use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningCredential;

final readonly class CredentialStatus
{
    public function __construct(private CompletionEvidence $evidence) {}

    public function current(LearningCredential $credential): string
    {
        $events = DB::table('learning_credential_events')->where('organization_id', $credential->organization_id)->where('credential_id', $credential->id)->pluck('kind')->all();
        if (in_array('withdrawn', $events, true)) {
            return 'withdrawn';
        }
        if (in_array('superseded', $events, true)) {
            return 'superseded';
        }
        if ($credential->state !== 'ready') {
            return $credential->state;
        }

        return $this->evidence->snapshotReviewNeeded($credential->organization_id, $credential->snapshot['evidence']) ? 'review_required' : 'valid';
    }
}
