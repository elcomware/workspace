<?php

namespace Modules\Learning\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Learning\FacilitatorNavigation;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

final readonly class FacilitatorAuthority implements FacilitatorNavigation
{
    public function __construct(private AccessControl $access, private CurriculumAuthority $manager) {}

    public function assigned(Membership $membership): bool
    {
        return $membership->status === 'active' && DB::table('learning_facilitators')->where('organization_id', $membership->organization_id)->where('membership_id', $membership->id)->where('active', true)->exists();
    }

    public function manages(Organization $organization, Membership $member): bool
    {
        return $member->organization_id === $organization->id && $member->status === 'active' && $this->access->hasPermission($member->user, $organization, 'learning.manage');
    }

    /** Must also be current and scoped to the attempt's exact offering. */
    public function canMark(Organization $organization, Membership $member, int $attemptId): bool
    {
        if ($this->manages($organization, $member)) {
            return true;
        }
        if ($member->organization_id !== $organization->id || $member->status !== 'active') {
            return false;
        }

        return DB::table('learning_attempts as a')->join('learning_grants as g', fn ($join) => $join->on('a.organization_id', 'g.organization_id')->on('a.grant_id', 'g.id'))
            ->join('learning_facilitators as f', fn ($join) => $join->on('g.organization_id', 'f.organization_id')->on('g.offering_id', 'f.offering_id'))
            ->where('a.organization_id', $organization->id)->where('a.id', $attemptId)->where('f.membership_id', $member->id)->where('f.active', true)->exists();
    }

    public function lockForMarking(Organization $organization, Membership $actor, int $attemptId): Membership
    {
        if ($this->manages($organization, $actor)) {
            return $this->manager->lock($organization, $actor);
        }
        $verified = Membership::query()->where('organization_id', $organization->id)->where('user_id', $actor->user_id)->whereKey($actor->id)->where('status', 'active')->lockForUpdate()->first();
        if ($verified === null) {
            $this->manager->invalid('assessment', 'This assessment cannot be marked.');
        }
        Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
        if (! $this->canMark($organization, $verified, $attemptId)) {
            $this->manager->invalid('assessment', 'This assessment cannot be marked.');
        }

        return $verified;
    }
}
