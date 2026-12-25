<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Jobs\BuildLearningCredential;
use Modules\Learning\Models\LearningCompletionRecord;
use Modules\Learning\Models\LearningCredential;
use Modules\Learning\Services\CompletionEvidence;
use Modules\Learning\Services\CredentialIssuance;
use Modules\Learning\Services\CurriculumAuthority;

final readonly class IssueLearningCredential
{
    public function __construct(private CurriculumAuthority $authority, private CompletionEvidence $evidence, private AuditTrail $audit, private CredentialIssuance $issuance) {}

    public function handle(Organization $organization, Membership $actor, int $recordId): LearningCredential
    {
        return DB::transaction(function () use ($organization, $actor, $recordId): LearningCredential {
            $actor = $this->authority->lock($organization, $actor);
            $record = LearningCompletionRecord::query()->where('organization_id', $organization->id)->whereKey($recordId)->lockForUpdate()->first();
            if ($record === null || $record->user_id === $actor->user_id) {
                $this->authority->invalid('credential', 'This certificate cannot be issued.');
            }
            $existing = LearningCredential::query()->where('organization_id', $organization->id)->where('completion_record_id', $recordId)->orderByDesc('revision')->first();
            if ($existing !== null && $existing->state !== 'failed') {
                return $existing;
            }
            if (! in_array(explode('-', strtolower($record->locale))[0], ['en', 'fr'], true)) {
                $this->authority->invalid('credential', 'This certificate template supports English and French.');
            }
            if ($existing === null ? $this->evidence->reviewNeeded($record) : $this->evidence->snapshotReviewNeeded($organization->id, $existing->snapshot['evidence'])) {
                $this->authority->invalid('credential', 'Review changed evidence before issuing a certificate.');
            }
            if ($existing === null) {
                $existing = $this->issuance->create($organization, $actor, $record, $record->evidence, 1);
            } else {
                $existing->update(['state' => 'pending']);
            }
            $this->audit->record($organization, $actor, 'learning.certificate_requested', 'learning_credential', $existing->id, []);
            BuildLearningCredential::dispatch($existing->id)->afterCommit();

            return $existing;
        });
    }
}
