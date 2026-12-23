<?php

namespace Modules\Performance\Services;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Performance\Models\QuestionnaireResultPublication;
use Modules\Performance\Support\QuestionnairePublicationAudience;

/** Narrow read model. Does not query or expose answers, reviewer roles or moderation internals. */
final class QuestionnairePublishedResult
{
    public function __construct(private readonly AccessControl $access, private readonly QuestionnairePublicationAudience $audience) {}

    /** @return array<string,mixed> */
    public function show(Organization $org, Membership $actor, int $targetId): array
    {
        $this->active($org, $actor);
        $target = DB::table('review_questionnaire_targets')->where('organization_id', $org->id)->where('id', $targetId)->first();
        abort_if($target === null, 404);
        $published = QuestionnaireResultPublication::query()->where('organization_id', $org->id)->where('target_id', $targetId)->orderByDesc('version')->firstOrFail();
        $member = $this->active($org, $actor);
        $permissions = $this->access->effectivePermissionCodes($member);
        $manager = in_array('performance.manage', $permissions, true) || in_array('access.manage', $permissions, true);
        $today = now()->toDateString();
        abort_unless($manager
            || ($published->subject_membership_id === $member->id && $this->audience->isSubject($org, $member, $target, $today))
            || ($published->audience_membership_id === $member->id && $this->audience->lead($org, $target, $today) === $member->id), 404);
        $this->active($org, $actor);

        return [
            'target' => $targetId,
            'version' => $published->version,
            'publishedAt' => $published->published_at->toIso8601String(),
            'axes' => $published->result['axes'], 'grade' => $published->result['grade'], 'nineBox' => $published->result['nineBox'],
            'policyVersion' => $published->result['policyVersion'],
        ];
    }

    private function active(Organization $org, Membership $actor): Membership
    {
        $member = $this->access->activeMembership($actor->user()->firstOrFail(), $org);
        abort_unless($member !== null && $member->id === $actor->id, 404);

        return $member;
    }
}
