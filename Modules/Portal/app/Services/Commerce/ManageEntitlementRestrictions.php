<?php

namespace Modules\Portal\Services\Commerce;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Portal\Models\CommerceEntitlementGrant;

/** Administrative access only. No refund, settlement, activation, or financial mutation. */
final class ManageEntitlementRestrictions
{
    public function __construct(private readonly AccessControl $access, private readonly AuditTrail $audit, private readonly EntitlementRestrictionHistory $history) {}

    public function hold(Organization $org, Membership $actor, int $grantId, int $expectedRevision, string $reason): int
    {
        return $this->append($org, $actor, $grantId, $expectedRevision, 'hold', null, $reason);
    }

    public function release(Organization $org, Membership $actor, int $grantId, int $expectedRevision, int $holdId, string $reason): int
    {
        return $this->append($org, $actor, $grantId, $expectedRevision, 'release', $holdId, $reason);
    }

    public function revoke(Organization $org, Membership $actor, int $grantId, int $expectedRevision, string $reason): int
    {
        return $this->append($org, $actor, $grantId, $expectedRevision, 'revoke', null, $reason);
    }

    private function append(Organization $org, Membership $actor, int $grantId, int $expectedRevision, string $kind, ?int $holdId, string $reason): int
    {
        return DB::transaction(function () use ($org, $actor, $grantId, $expectedRevision, $kind, $holdId, $reason): int {
            abort_unless(Auth::guard('web')->id() === $actor->user_id, 403);
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $actor = $this->access->lockGlobalPermission($org, $actor, 'access.manage');
            $grant = CommerceEntitlementGrant::query()->where('organization_id', $org->id)->whereKey($grantId)->lockForUpdate()->firstOrFail();
            $state = $this->history->read($grant);
            $reason = trim($reason);
            if ($state === null || $state['revision'] !== $expectedRevision || $state['restrictions']->revoked
                || $state['revision'] >= EntitlementRestrictionHistory::LIMIT
                || ($kind !== 'revoke' && $state['revision'] >= EntitlementRestrictionHistory::LIMIT - 1) || mb_strlen($reason) < 1 || mb_strlen($reason) > 500
                || ($kind === 'release' && ! in_array($holdId, $state['holds'], true))) {
                throw ValidationException::withMessages(['entitlement' => __('commerce-entitlement.restriction_unavailable')]);
            }
            $id = DB::table('commerce_entitlement_events')->insertGetId(['organization_id' => $org->id, 'grant_id' => $grantId,
                'actor_id' => $actor->id, 'revision' => $expectedRevision + 1, 'kind' => $kind, 'hold_id' => $holdId, 'case_reason' => $reason, 'recorded_at' => now()]);
            $this->audit->record($org, $actor, 'commerce.entitlement.'.$kind, 'commerce_entitlement_grant', $grantId,
                ['event_id' => $id, 'revision' => $expectedRevision + 1, 'hold_id' => $holdId]);

            return $id;
        });
    }
}
