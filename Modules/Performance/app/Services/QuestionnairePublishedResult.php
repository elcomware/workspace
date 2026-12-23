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
    public function show(Organization $org, Membership $actor, int $targetId, ?int $version = null, ?int $before = null): array
    {
        $this->active($org, $actor);
        $target = DB::table('review_questionnaire_targets')->where('organization_id', $org->id)->where('id', $targetId)->first();
        abort_if($target === null, 404);
        $publications = QuestionnaireResultPublication::query()->where('organization_id', $org->id)->where('target_id', $targetId);
        $latest = (clone $publications)->orderByDesc('version')->firstOrFail();
        $published = $version === null || $version === $latest->version ? $latest : (clone $publications)->where('version', $version)->firstOrFail();
        $member = $this->active($org, $actor);
        $permissions = $this->access->effectivePermissionCodes($member);
        $manager = in_array('performance.manage', $permissions, true) || in_array('access.manage', $permissions, true);
        $today = now()->toDateString();
        $subject = $latest->subject_membership_id === $member->id
            && $this->audience->isSubject($org, $member, $target, $today);
        $lead = ! $manager && $latest->audience_membership_id === $member->id
            && $this->audience->lead($org, $target, $today) === $member->id;
        abort_unless($manager || ($subject && $published->subject_membership_id === $member->id) || ($lead && $published->audience_membership_id === $member->id), 404);
        $this->active($org, $actor);
        $history = (clone $publications)
            ->when(! $manager, fn ($q) => $q->where(fn ($own) => $own
                ->when($subject, fn ($q) => $q->where('subject_membership_id', $member->id))
                ->when($lead, fn ($q) => $q->orWhere('audience_membership_id', $member->id))))
            ->when($before !== null, fn ($q) => $q->where('version', '<', $before))
            ->orderByDesc('version')->limit(26)->get(['id', 'version', 'published_at']);
        $acknowledged = $subject && $published->subject_membership_id === $member->id
            && DB::table('questionnaire_result_acknowledgments')->where('organization_id', $org->id)->where('target_id', $targetId)->where('publication_id', $published->id)->where('subject_membership_id', $member->id)->exists();

        return [
            'target' => $targetId,
            'version' => $published->version,
            'publishedAt' => $published->published_at->toIso8601String(),
            'axes' => $published->result['axes'], 'grade' => $published->result['grade'], 'nineBox' => $published->result['nineBox'],
            'policyVersion' => $published->result['policyVersion'],
            'current' => $published->id === $latest->id,
            'canAcknowledge' => $subject && $published->subject_membership_id === $member->id && $published->id === $latest->id && ! $acknowledged,
            'acknowledged' => $acknowledged,
            'history' => $history->take(25)->map(fn (QuestionnaireResultPublication $row): array => ['version' => $row->version, 'publishedAt' => $row->published_at->toIso8601String()])->values()->all(),
            'historyNext' => $history->count() > 25 ? $history->get(24)?->version : null,
        ];
    }

    private function active(Organization $org, Membership $actor): Membership
    {
        $member = $this->access->activeMembership($actor->user()->firstOrFail(), $org);
        abort_unless($member !== null && $member->id === $actor->id, 404);

        return $member;
    }
}
