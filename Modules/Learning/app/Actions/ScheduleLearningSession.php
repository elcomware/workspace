<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\CurriculumRelease;
use Modules\Learning\Models\LearningOffering;
use Modules\Learning\Models\LearningSession;
use Modules\Learning\Services\CurriculumAuthority;
use Modules\Learning\Services\LearningSessionTiming;

final readonly class ScheduleLearningSession
{
    public function __construct(private CurriculumAuthority $authority, private AuditTrail $audit) {}

    /** @param array<string,string> $titles */
    public function save(Organization $organization, Membership $actor, int $offeringId, ?int $sessionId, int $revision, array $titles, string $day, string $start, string $end, string $timezone, string $mode, ?string $location, #[\SensitiveParameter] ?string $joinUrl, ?int $instructorId = null): LearningSession
    {
        try {
            $timing = LearningSessionTiming::resolve($day, $start, $end, $timezone);
        } catch (\InvalidArgumentException $e) {
            $this->authority->invalid('time', $e->getMessage());
        }
        $starts = Carbon::parse($timing['start']);
        $ends = Carbon::parse($timing['end']);

        return DB::transaction(function () use ($organization, $actor, $offeringId, $sessionId, $revision, $titles, $day, $timezone, $mode, $location, $joinUrl, $starts, $ends, $instructorId): LearningSession {
            $actor = $this->authority->lock($organization, $actor);
            $offering = LearningOffering::query()->where('organization_id', $organization->id)->whereKey($offeringId)->lockForUpdate()->first();
            if ($offering === null || $offering->state === 'closed' || $starts <= now() || ($offering->starts_at !== null && $starts < $offering->starts_at) || ($offering->ends_at !== null && $ends > $offering->ends_at)) {
                $this->authority->invalid('session', 'Choose a future session within the offering access period.');
            }
            if ($instructorId !== null && ! DB::table('learning_facilitators as f')->join('memberships as m', fn ($j) => $j->on('f.organization_id', 'm.organization_id')->on('f.membership_id', 'm.id'))->where('f.organization_id', $organization->id)->where('f.offering_id', $offeringId)->where('f.membership_id', $instructorId)->where('f.active', true)->where('m.status', 'active')->exists()) {
                $this->authority->invalid('instructor', 'Choose a facilitator assigned to this offering.');
            }
            $release = CurriculumRelease::query()->where('organization_id', $organization->id)->whereKey($offering->release_id)->firstOrFail();
            if (! isset($titles[$offering->locale]) || count($titles) > count($release->locales)) {
                $this->authority->invalid('titles', 'Enter a session title in the offering language.');
            }
            foreach ($titles as $locale => $title) {
                if (! in_array($locale, $release->locales, true) || trim($title) === '' || mb_strlen($title) > 180) {
                    $this->authority->invalid('titles', 'Choose reviewed offering languages and short session titles.');
                }
                $titles[$locale] = trim($title);
            }
            if (! in_array($mode, ['online', 'in_person'], true) || ($mode === 'online' && ($joinUrl === null || strlen($joinUrl) > 2048 || ! filter_var($joinUrl, FILTER_VALIDATE_URL) || parse_url($joinUrl, PHP_URL_SCHEME) !== 'https' || parse_url($joinUrl, PHP_URL_USER) !== null || $location !== null)) || ($mode === 'in_person' && ($location === null || trim($location) === '' || mb_strlen($location) > 300 || $joinUrl !== null))) {
                $this->authority->invalid('mode', 'Set an HTTPS meeting link or an in-person location.');
            }
            $session = $sessionId === null ? null : LearningSession::query()->where('organization_id', $organization->id)->where('offering_id', $offeringId)->whereKey($sessionId)->lockForUpdate()->first();
            if (($sessionId === null && $revision !== 0) || ($sessionId !== null && ($session === null || $session->revision !== $revision || $session->state !== 'scheduled' || $session->starts_at <= now()))) {
                $this->authority->invalid('session', 'Refresh the current session before editing.');
            }
            $overlap = LearningSession::query()->where('organization_id', $organization->id)->where('offering_id', $offeringId)->where('state', 'scheduled')->where('starts_at', '<', $ends)->where('ends_at', '>', $starts);
            if ($session !== null) {
                $overlap->where('id', '!=', $session->id);
            }
            if ($overlap->exists()) {
                $this->authority->invalid('time', 'This session overlaps another scheduled session.');
            }
            $values = ['titles' => $titles, 'local_day' => $day, 'timezone' => $timezone, 'starts_at' => $starts, 'ends_at' => $ends, 'mode' => $mode, 'location' => $location, 'join_url' => $joinUrl, 'instructor_id' => $instructorId, 'revision' => $revision + 1];
            if ($session === null) {
                $session = LearningSession::query()->create(['organization_id' => $organization->id, 'offering_id' => $offeringId, 'state' => 'scheduled', 'created_by' => $actor->id] + $values);
            } else {
                $session->update($values);
            }
            $this->audit->record($organization, $actor, 'learning.session_saved', 'learning_session', $session->id, ['revision' => $session->revision, 'offering_id' => $offeringId]);

            return $session;
        });
    }

    public function cancel(Organization $organization, Membership $actor, int $id, int $revision, string $reason): void
    {
        DB::transaction(function () use ($organization, $actor, $id, $revision, $reason): void {
            $actor = $this->authority->lock($organization, $actor);
            $row = LearningSession::query()->where('organization_id', $organization->id)->whereKey($id)->lockForUpdate()->first();
            if ($row === null || $row->state !== 'scheduled' || $row->revision !== $revision || $row->starts_at <= now() || trim($reason) === '' || mb_strlen($reason) > 500) {
                $this->authority->invalid('session', 'This session cannot be cancelled.');
            }
            $row->update(['state' => 'cancelled', 'revision' => $revision + 1, 'cancelled_by' => $actor->id, 'cancellation_reason' => trim($reason)]);
            $this->audit->record($organization, $actor, 'learning.session_cancelled', 'learning_session', $row->id, ['revision' => $row->revision]);
        });
    }
}
