<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Jobs\BuildLearningCredential;
use Modules\Learning\Models\LearningCompletionRecord;
use Modules\Learning\Models\LearningCredential;
use Modules\Learning\Models\LearningGrant;
use Modules\Learning\Services\CompletionEvidence;
use Modules\Learning\Services\CredentialIssuance;
use Modules\Learning\Services\CredentialStatus;
use Modules\Learning\Services\CurriculumAuthority;

final readonly class ReissueLearningCredential
{
    public function __construct(private CurriculumAuthority $authority, private CompletionEvidence $evidence, private CredentialIssuance $issuance, private CredentialStatus $status, private AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, int $recordId, int $previousId, string $reason): LearningCredential
    {
        return DB::transaction(function () use ($organization, $actor, $recordId, $previousId, $reason): LearningCredential {
            $actor = $this->authority->lock($organization, $actor);
            $record = LearningCompletionRecord::query()->where('organization_id', $organization->id)->whereKey($recordId)->lockForUpdate()->first();
            if ($record === null || $record->user_id === $actor->user_id || trim($reason) === '' || mb_strlen($reason) > 1000) {
                $this->authority->invalid('credential', 'Choose a valid certificate and reason for reissue.');
            }
            $previous = LearningCredential::query()->where('organization_id', $organization->id)->where('completion_record_id', $recordId)->orderByDesc('revision')->lockForUpdate()->first();
            if ($previous === null || $previous->id !== $previousId || $previous->revision >= 20 || ! in_array($this->status->current($previous), ['review_required', 'withdrawn'], true)) {
                $this->authority->invalid('credential', 'This certificate is not available for reissue.');
            }
            $grant = LearningGrant::query()->where('organization_id', $organization->id)->whereKey($record->grant_id)->lockForUpdate()->firstOrFail();
            $evidence = $this->evidence->evaluate($grant);
            if (! $evidence['eligible']) {
                $this->authority->invalid('credential', 'The required learning evidence is not complete.');
            }
            $replacement = $this->issuance->create($organization, $actor, $record, $evidence, $previous->revision + 1);
            DB::table('learning_credential_events')->insert(['organization_id' => $organization->id, 'credential_id' => $replacement->id, 'actor_id' => $actor->id, 'related_credential_id' => $previous->id, 'kind' => 'replacement_requested', 'reason' => trim($reason), 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->record($organization, $actor, 'learning.certificate_reissue_requested', 'learning_credential', $replacement->id, ['previous_id' => $previous->id]);
            BuildLearningCredential::dispatch($replacement->id)->afterCommit();

            return $replacement;
        });
    }
}
