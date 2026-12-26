<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Learning\ClientLearningAccessChanges;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningGrant;
use Modules\Learning\Services\CurriculumAuthority;

final readonly class ChangeLearningGrant implements ClientLearningAccessChanges
{
    public function __construct(private CurriculumAuthority $authority, private AuditTrail $audit, private AccessControl $access) {}

    public function handle(Organization $organization, Membership $actor, int $grantId, string $decision, string $reason): LearningGrant
    {
        return DB::transaction(function () use ($organization, $actor, $grantId, $decision, $reason): LearningGrant {
            $actor = $this->authority->lock($organization, $actor);
            $grant = LearningGrant::query()->where('organization_id', $organization->id)->whereKey($grantId)->lockForUpdate()->first();

            return $this->apply($organization, $actor, $grant, $decision, $reason);
        });
    }

    public function changeForClient(Organization $organization, Membership $actor, int $clientId, int $grantId, string $decision, string $expectedState, int $expectedRevision, string $reason): void
    {
        DB::transaction(function () use ($organization, $actor, $clientId, $grantId, $decision, $expectedState, $expectedRevision, $reason): void {
            abort_unless(Auth::guard('web')->id() === $actor->user_id, 403);
            abort_unless(in_array($decision, ['suspend', 'resume', 'revoke'], true), 422);
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.client_accounts.view');
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.client_learning.view');
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.client_learning.'.$decision);
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $grant = LearningGrant::query()->where('organization_id', $organization->id)->where('user_id', $clientId)->whereKey($grantId)->lockForUpdate()->firstOrFail();
            $revision = DB::table('learning_grant_events')->where('organization_id', $organization->id)->where('grant_id', $grantId)->count();
            if ($revision !== $expectedRevision || $grant->state !== $expectedState || ! in_array($expectedState, ['active', 'suspended'], true)
                || ($decision === 'resume' && $expectedState !== 'suspended') || ($decision === 'suspend' && ($expectedState !== 'active' || ($grant->ends_at !== null && $grant->ends_at <= now())))) {
                $this->authority->invalid('grant', 'This course access change is no longer available.');
            }
            $this->apply($organization, $actor, $grant, $decision, $reason);
        }, 3);
    }

    private function apply(Organization $organization, Membership $actor, ?LearningGrant $grant, string $decision, string $reason): LearningGrant
    {
        $reason = trim($reason);
        $next = match ($decision) {
            'suspend' => 'suspended','resume' => 'active','revoke' => 'revoked',default => null
        };
        if ($grant === null || $next === null || $reason === '' || mb_strlen($reason) > 500 || $grant->user_id === $actor->user_id) {
            $this->authority->invalid('grant', 'Choose a valid course access change and reason.');
        }
        if ($grant->state === $next) {
            return $grant;
        }
        if ($grant->state === 'revoked' || ($decision === 'resume' && ($grant->state !== 'suspended' || ($grant->ends_at !== null && $grant->ends_at <= now()))) || ($decision === 'suspend' && $grant->state !== 'active')) {
            $this->authority->invalid('grant', 'This course access change is no longer available.');
        }
        $old = $grant->state;
        $grant->update(['state' => $next]);
        DB::table('learning_grant_events')->insert(['organization_id' => $organization->id, 'grant_id' => $grant->id, 'actor_id' => $actor->id, 'from_state' => $old, 'to_state' => $next, 'reason' => $reason, 'created_at' => now()]);
        $this->audit->record($organization, $actor, 'learning.grant_changed', 'learning_grant', $grant->id, ['from' => $old, 'to' => $next]);

        return $grant;
    }
}
