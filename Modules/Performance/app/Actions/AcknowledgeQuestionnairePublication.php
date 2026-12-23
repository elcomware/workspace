<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\People\ReviewStaffDirectory;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\QuestionnaireResultPublication;
use Modules\Performance\Models\ReviewCycle;

final class AcknowledgeQuestionnairePublication
{
    public function __construct(private readonly AccessControl $access, private readonly ReviewStaffDirectory $staff, private readonly AuditTrail $audit) {}

    public function handle(Organization $org, Membership $actor, int $targetId, int $expectedVersion): void
    {
        $this->active($org, $actor);

        DB::transaction(function () use ($org, $actor, $targetId, $expectedVersion): void {
            $user = User::query()->whereKey($actor->user_id)->sharedLock()->firstOrFail();
            abort_unless($user->hasVerifiedEmail(), 404);
            Membership::query()->where('organization_id', $org->id)->where('user_id', $user->id)->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $targets = DB::table('review_questionnaire_targets')->where('organization_id', $org->id)->where('id', $targetId);
            $cycleId = (clone $targets)->value('cycle_id');
            abort_if($cycleId === null, 404);
            ReviewCycle::query()->where('organization_id', $org->id)->where('workflow', 'questionnaire')->whereKey((int) $cycleId)->lockForUpdate()->firstOrFail();
            $target = $targets->where('cycle_id', (int) $cycleId)->lockForUpdate()->firstOrFail();
            $latest = QuestionnaireResultPublication::query()->where('organization_id', $org->id)->where('target_id', $targetId)->orderByDesc('version')->firstOrFail();
            $member = $this->active($org, $actor);
            abort_unless($latest->subject_membership_id === $member->id && $target->subject_kind === 'employee' && $target->employee_id !== null
                && $this->staff->lockSubjectEmployee($org->id, $member->id, (int) $target->employee_id, now()->toDateString()), 404);
            if ($latest->version !== $expectedVersion) {
                throw ValidationException::withMessages(['version' => __('A newer result is available. Review that version before acknowledging.')]);
            }
            $receipts = DB::table('questionnaire_result_acknowledgments')->where('organization_id', $org->id)
                ->where('target_id', $targetId)->where('publication_id', $latest->id)->where('subject_membership_id', $member->id);
            if ($receipts->exists()) {
                return;
            }

            $receiptId = (int) DB::table('questionnaire_result_acknowledgments')->insertGetId([
                'organization_id' => $org->id, 'target_id' => $targetId, 'publication_id' => $latest->id,
                'subject_membership_id' => $member->id, 'acknowledged_at' => now(),
            ]);
            $this->audit->record($org, $member, 'performance.questionnaire.result_acknowledged', 'questionnaire_result_acknowledgment', $receiptId, [
                'target_id' => $targetId, 'publication_id' => $latest->id, 'version' => $latest->version,
            ]);
        }, 3);
    }

    private function active(Organization $org, Membership $actor): Membership
    {
        $member = $this->access->activeMembership($actor->user()->firstOrFail(), $org);
        abort_unless($member !== null && $member->id === $actor->id, 404);

        return $member;
    }
}
