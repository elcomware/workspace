<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Learning\Jobs\BuildLearningCredential;
use Modules\Learning\Models\LearningCompletionRecord;
use Modules\Learning\Models\LearningCredential;
use Modules\Learning\Services\CompletionEvidence;
use Modules\Learning\Services\CurriculumAuthority;

final readonly class IssueLearningCredential
{
    public function __construct(private CurriculumAuthority $authority, private CompletionEvidence $evidence, private AuditTrail $audit) {}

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
            if ($this->evidence->reviewNeeded($record)) {
                $this->authority->invalid('credential', 'Review changed evidence before issuing a certificate.');
            }
            if ($existing === null) {
                $brand = $organization->slug === config('learning.brand_organization') ? ['name' => config('learning.brand_name'), 'tagline' => config(str_starts_with($record->locale, 'fr') ? 'learning.brand_tagline_fr' : 'learning.brand_tagline_en')] : null;
                $existing = LearningCredential::query()->create(['organization_id' => $organization->id, 'completion_record_id' => $recordId, 'issued_by' => $actor->id, 'revision' => 1, 'reference' => (string) Str::ulid(), 'template' => 'elcomware-landscape-v1', 'state' => 'pending', 'snapshot' => ['brand' => $brand, 'issuer' => $record->issuer_name, 'learner' => $record->learner_name, 'course' => $record->course_title, 'locale' => $record->locale, 'rule' => $record->evidence['rule'], 'evidence' => $record->evidence], 'issued_at' => now()]);
            } else {
                $existing->update(['state' => 'pending']);
            }
            $this->audit->record($organization, $actor, 'learning.certificate_requested', 'learning_credential', $existing->id, []);
            BuildLearningCredential::dispatch($existing->id)->afterCommit();

            return $existing;
        });
    }
}
