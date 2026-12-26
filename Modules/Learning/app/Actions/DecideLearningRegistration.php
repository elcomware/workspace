<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningGrant;
use Modules\Learning\Models\LearningOffering;
use Modules\Learning\Models\LearningRegistration;
use Modules\Learning\Services\CurriculumAuthority;
use Modules\Learning\Services\LearningRegistrationNotifier;

final readonly class DecideLearningRegistration
{
    public function __construct(private CurriculumAuthority $authority, private AuditTrail $audit, private LearningRegistrationNotifier $notifications) {}

    public function handle(Organization $organization, Membership $actor, int $registrationId, string $decision, ?string $reason): ?LearningGrant
    {
        return DB::transaction(function () use ($organization, $actor, $registrationId, $decision, $reason): ?LearningGrant {
            $actor = $this->authority->lock($organization, $actor);
            $registration = LearningRegistration::query()->where('organization_id', $organization->id)->whereKey($registrationId)->first();
            if ($registration === null || ! in_array($decision, ['approve', 'reject'], true) || ($reason !== null && mb_strlen(trim($reason)) > 500) || ($decision === 'reject' && trim($reason ?? '') === '') || $registration->user_id === $actor->user_id) {
                $this->authority->invalid('registration', 'This registration decision is not available.');
            }
            $offering = LearningOffering::query()->where('organization_id', $organization->id)->whereKey($registration->offering_id)->lockForUpdate()->firstOrFail();
            $registration = LearningRegistration::query()->where('organization_id', $organization->id)->whereKey($registrationId)->lockForUpdate()->firstOrFail();
            if (DB::table('learning_paid_policies')->where('organization_id', $organization->id)->where('offering_id', $offering->id)->exists()) {
                $this->authority->invalid('registration', 'This offering requires a verified training purchase.');
            }
            if ($registration->state === 'approved' && $decision === 'approve') {
                return LearningGrant::query()->where('organization_id', $organization->id)->where('registration_id', $registrationId)->firstOrFail();
            }
            if ($registration->state !== 'requested') {
                $this->authority->invalid('registration', 'This registration has already been decided.');
            }
            $grant = null;
            if ($decision === 'approve') {
                $verified = User::query()->whereKey($registration->user_id)->whereNotNull('email_verified_at')->lockForUpdate()->exists();
                if (! $verified || $offering->state !== 'open' || ($offering->ends_at !== null && $offering->ends_at <= now())) {
                    $this->authority->invalid('offering', 'This offering is not available.');
                }
                if ($offering->capacity !== null && LearningRegistration::query()->where('organization_id', $organization->id)->where('offering_id', $offering->id)->where('state', 'approved')->count() >= $offering->capacity) {
                    $this->authority->invalid('capacity', 'No seats remain in this offering.');
                }
                $grant = LearningGrant::query()->create(['organization_id' => $organization->id, 'offering_id' => $offering->id, 'release_id' => $offering->release_id, 'registration_id' => $registrationId, 'user_id' => $registration->user_id, 'state' => 'active', 'starts_at' => $offering->starts_at ?? now(), 'ends_at' => $offering->ends_at]);
            }
            $registration->update(['state' => $decision === 'approve' ? 'approved' : 'rejected', 'decided_by' => $actor->id, 'decided_at' => now(), 'reason' => $reason === null ? null : trim($reason)]);
            $this->audit->record($organization, $actor, 'learning.registration_decided', 'learning_registration', $registrationId, ['decision' => $decision, 'offering_id' => $offering->id]);

            $this->notifications->notify($registration);

            return $grant;
        });
    }
}
