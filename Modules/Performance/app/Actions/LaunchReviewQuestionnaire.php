<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\ReviewScopeDirectory;
use App\Contracts\People\ReviewStaffDirectory;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\Appraisal;
use Modules\Performance\Models\ReviewCycle;
use Modules\Performance\Models\ReviewTemplateVersion;
use Modules\Performance\Services\ReviewRoster;
use Modules\Performance\Support\ReviewTemplateAuthorizer;

/** Launch one immutable individual assessment batch from a confirmed roster. */
final class LaunchReviewQuestionnaire
{
    public function __construct(private readonly ReviewTemplateAuthorizer $authorizer, private readonly ReviewRoster $rosters, private readonly ReviewStaffDirectory $staff, private readonly ReviewScopeDirectory $scopes, private readonly AuditTrail $audit, private readonly LaunchConfirmedQuestionnaireRoster $confirmed) {}

    public function handle(Organization $org, Membership $actor, int $cycleId, int $rosterId, int $versionId): int
    {
        $this->authorizer->manager($org, $actor);

        return DB::transaction(function () use ($org, $actor, $cycleId, $rosterId, $versionId): int {
            // Same confirmer lock as ConfirmReviewRoster, followed by cycle.
            Membership::query()->where('organization_id', $org->id)->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $cycle = ReviewCycle::query()->where('organization_id', $org->id)->whereKey($cycleId)->lockForUpdate()->firstOrFail();
            $manager = $this->authorizer->manager($org, $actor);
            $roster = DB::table('review_roster_proposals')->where('organization_id', $org->id)->where('confirmed_by', $manager->id)->where('id', $rosterId)->first();
            abort_if($roster === null, 404);
            $version = ReviewTemplateVersion::query()->where('organization_id', $org->id)->whereKey($versionId)->firstOrFail();
            $existing = DB::table('review_questionnaire_launches')->where('organization_id', $org->id)->where('cycle_id', $cycleId)->where('roster_id', $rosterId)->first();
            if ($existing !== null) {
                if ((int) $existing->template_version_id !== $versionId || (int) $existing->launched_by !== $manager->id) {
                    $this->invalid('A different questionnaire already uses this roster.');
                }

                return (int) $existing->id;
            }
            $today = now()->toDateString();
            if ($cycle->workflow !== 'questionnaire' || $cycle->status !== 'open' || $today < $cycle->starts->toDateString() || $today > $cycle->ends->toDateString()) {
                $this->invalid('Choose an open questionnaire cycle.');
            }
            $latest = DB::table('review_roster_proposals')->where('organization_id', $org->id)->where('confirmed_by', $manager->id)->where('preview_hash', $roster->preview_hash)->max('id');
            $frozen = DB::table('review_questionnaire_roster_snapshots')->where('organization_id', $org->id)->where('proposal_id', $rosterId)->first();
            if ($frozen !== null) {
                if ((int) $latest !== $rosterId) {
                    $this->invalid('Review roster changed. Refresh the preview.');
                }

                return $this->confirmed->handle($org, $actor, $cycleId, $rosterId, $versionId, $roster, $frozen);
            }
            $preview = $this->rosters->preview($org->id, substr((string) $roster->as_of, 0, 10), (string) $roster->scope, $roster->subject_id === null ? null : (int) $roster->subject_id, (bool) $roster->include_descendants);
            if ((int) $latest !== $rosterId || $preview === null || ! hash_equals((string) $roster->preview_hash, $preview['fingerprint'])) {
                $this->invalid('Review roster changed. Refresh the preview.');
            }
            $entries = DB::table('review_roster_proposal_entries')->where('organization_id', $org->id)->where('proposal_id', $rosterId)->orderBy('employee_id')->get(['employee_id', 'manager_id', 'peer_id']);
            $expected = array_column($preview['subjects'], 'employee_id');
            sort($expected);
            $ids = $entries->map(static fn ($row): int => (int) $row->employee_id)->all();
            if ($expected === [] || $expected !== $ids) {
                $this->invalid('Confirm every colleague in the current roster.');
            }
            $people = [];
            foreach ($this->staff->onDate($org->id, $today) as $person) {
                $people[$person->employeeId] = $person->membershipId;
            }
            $active = array_fill_keys($this->scopes->onDate($org->id, $today)->activeMembershipIds, true);
            $snapshot = [];
            foreach ($entries as $entry) {
                $employeeId = (int) $entry->employee_id;
                $reviewers = ['self' => $employeeId, 'peer' => (int) $entry->peer_id, 'manager' => (int) $entry->manager_id];
                if (! array_key_exists($employeeId, $people)) {
                    $this->invalid('The colleague is no longer in the review roster.');
                }
                $members = [];
                $roles = [];
                foreach ($version->definition['reviewers'] as $rule) {
                    $role = (string) $rule['role'];
                    $reviewerId = $reviewers[$role];
                    $membership = $people[$reviewerId] ?? null;
                    if ($membership === null || ! isset($active[$membership]) || isset($members[$membership])) {
                        $this->invalid('Choose different eligible reviewers with active accounts.');
                    }
                    $members[$membership] = true;
                    $roles[] = ['role' => $role, 'reviewer_employee_id' => $reviewerId, 'reviewer_membership_id' => $membership, 'performance_weight' => $rule['performance'], 'development_weight' => $rule['development']];
                }
                $snapshot[$employeeId] = $roles;
            }
            if (DB::table('review_questionnaire_targets')->where('organization_id', $org->id)->where('cycle_id', $cycleId)->whereIntegerInRaw('employee_id', $ids)->exists()
                || Appraisal::query()->where('organization_id', $org->id)->where('cycle_id', $cycleId)->whereIntegerInRaw('employee_id', $ids)->exists()) {
                $this->invalid('A colleague already has a review in this cycle.');
            }
            $manager = $this->authorizer->manager($org, $actor);
            $launchId = (int) DB::table('review_questionnaire_launches')->insertGetId(['organization_id' => $org->id, 'cycle_id' => $cycleId, 'roster_id' => $rosterId, 'template_version_id' => $versionId, 'launched_by' => $manager->id, 'launched_at' => now()]);
            $targets = [];
            foreach ($ids as $id) {
                $targets[] = ['organization_id' => $org->id, 'cycle_id' => $cycleId, 'launch_id' => $launchId, 'subject_kind' => 'employee', 'subject_key' => 'employee:'.$id, 'employee_id' => $id, 'subject_membership_id_at_launch' => isset($active[$people[$id] ?? 0]) ? $people[$id] : null];
            }
            foreach (array_chunk($targets, 100) as $chunk) {
                DB::table('review_questionnaire_targets')->insert($chunk);
            }
            $targetIds = DB::table('review_questionnaire_targets')->where('organization_id', $org->id)->where('launch_id', $launchId)->pluck('id', 'employee_id');
            $assignments = [];
            foreach ($snapshot as $employee => $roles) {
                foreach ($roles as $role) {
                    $assignments[] = $role + ['organization_id' => $org->id, 'target_id' => (int) $targetIds->get($employee), 'assigned_at' => now()];
                }
            }
            foreach (array_chunk($assignments, 100) as $chunk) {
                DB::table('review_questionnaire_assignments')->insert($chunk);
            }
            $this->audit->record($org, $manager, 'performance.questionnaire.launched', 'review_questionnaire_launch', $launchId, ['cycle_id' => $cycleId, 'roster_id' => $rosterId, 'template_version_id' => $versionId, 'targets' => count($ids)]);

            return $launchId;
        }, 3);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['launch' => __($message)]);
    }
}
