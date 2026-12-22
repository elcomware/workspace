<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;

final class ReportingRateAccess
{
    public function __construct(private readonly AccessControl $access) {}

    public function authorize(Organization $org, Membership $actor): void
    {
        abort_unless($actor->organization_id === $org->id, 403);
        $member = Membership::query()->where('organization_id', $org->id)->whereKey($actor->id)
            ->where('user_id', $actor->user_id)->where('status', 'active')->first();
        $user = $member === null ? null : User::query()->find($member->user_id);
        abort_unless($member !== null && $user !== null && $user->hasVerifiedEmail(), 403);
        $codes = $this->access->effectivePermissionCodes($member);
        abort_unless(in_array('finance.manage', $codes, true) || in_array('access.manage', $codes, true), 403);
    }
}
