<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningCompletionRecord;
use Modules\Learning\Models\LearningCredential;
use Modules\Learning\Services\CredentialStatus;
use Modules\Learning\Services\CurriculumAuthority;

final readonly class WithdrawLearningCredential
{
    public function __construct(private CurriculumAuthority $authority, private CredentialStatus $status, private AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, int $recordId, int $credentialId, string $reason): void
    {
        DB::transaction(function () use ($organization, $actor, $recordId, $credentialId, $reason): void {
            $actor = $this->authority->lock($organization, $actor);
            $record = LearningCompletionRecord::query()->where('organization_id', $organization->id)->whereKey($recordId)->lockForUpdate()->first();
            $credential = LearningCredential::query()->where('organization_id', $organization->id)->where('completion_record_id', $recordId)->whereKey($credentialId)->lockForUpdate()->first();
            if ($record === null || $record->user_id === $actor->user_id || $credential === null || trim($reason) === '' || mb_strlen($reason) > 1000) {
                $this->authority->invalid('credential', 'Choose a valid certificate and reason for withdrawal.');
            }
            $status = $this->status->current($credential);
            if ($status === 'withdrawn') {
                return;
            }
            if (! in_array($status, ['valid', 'review_required'], true)) {
                $this->authority->invalid('credential', 'This certificate is not available for withdrawal.');
            }
            DB::table('learning_credential_events')->insert(['organization_id' => $organization->id, 'credential_id' => $credentialId, 'actor_id' => $actor->id, 'kind' => 'withdrawn', 'reason' => trim($reason), 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->record($organization, $actor, 'learning.certificate_withdrawn', 'learning_credential', $credentialId, []);
        });
    }
}
