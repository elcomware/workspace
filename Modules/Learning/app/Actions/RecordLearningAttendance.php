<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningGrant;
use Modules\Learning\Models\LearningSession;
use Modules\Learning\Services\CurriculumAuthority;
use Modules\Learning\Services\FacilitatorAuthority;

final readonly class RecordLearningAttendance
{
    public function __construct(private CurriculumAuthority $authority, private FacilitatorAuthority $facilitators, private AuditTrail $audit) {}

    public function record(Organization $organization, Membership $actor, int $sessionId, int $grantId, int $revision, string $status, ?string $reason): void
    {
        DB::transaction(function () use ($organization, $actor, $sessionId, $grantId, $revision, $status, $reason): void {
            $actor = Membership::query()->where('organization_id', $organization->id)->where('user_id', $actor->user_id)->whereKey($actor->id)->where('status', 'active')->lockForUpdate()->first();
            if ($actor === null) {
                $this->authority->invalid('attendance', 'This attendance cannot be recorded.');
            }
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $session = LearningSession::query()->where('organization_id', $organization->id)->whereKey($sessionId)->lockForUpdate()->first();
            if ($session === null || $session->state !== 'scheduled' || $session->starts_at > now() || ! in_array($status, ['attended', 'absent', 'excused'], true) || ($revision > 0 && trim($reason ?? '') === '') || mb_strlen($reason ?? '') > 500) {
                $this->authority->invalid('attendance', 'This attendance cannot be recorded.');
            }
            if (! $this->facilitators->manages($organization, $actor) && ! DB::table('learning_facilitators')->where('organization_id', $organization->id)->where('offering_id', $session->offering_id)->where('membership_id', $actor->id)->where('active', true)->exists()) {
                $this->authority->invalid('attendance', 'This attendance cannot be recorded.');
            }
            $grant = LearningGrant::query()->where('organization_id', $organization->id)->where('offering_id', $session->offering_id)->whereKey($grantId)->first();
            if ($grant === null || $grant->user_id === $actor->user_id || $grant->starts_at >= $session->ends_at || ($grant->ends_at !== null && $grant->ends_at <= $session->starts_at)) {
                $this->authority->invalid('attendance', 'This attendance cannot be recorded.');
            }
            $prior = (int) DB::table('learning_session_attendance')->where('organization_id', $organization->id)->where('session_id', $sessionId)->where('grant_id', $grantId)->max('revision');
            if ($prior !== $revision) {
                $this->authority->invalid('attendance', 'Refresh the current attendance before recording.');
            }
            $id = DB::table('learning_session_attendance')->insertGetId(['organization_id' => $organization->id, 'session_id' => $sessionId, 'offering_id' => $session->offering_id, 'grant_id' => $grantId, 'learner_user_id' => $grant->user_id, 'recorded_by' => $actor->id, 'revision' => $revision + 1, 'status' => $status, 'reason' => $reason === null ? null : trim($reason), 'created_at' => now()]);
            $this->audit->record($organization, $actor, 'learning.attendance_recorded', 'learning_session_attendance', $id, ['session_id' => $sessionId, 'grant_id' => $grantId, 'revision' => $revision + 1, 'status' => $status]);
        });
    }
}
