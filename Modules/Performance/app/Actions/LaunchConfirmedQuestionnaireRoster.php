<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\Appraisal;
use Modules\Performance\Services\QuestionnaireRosterPreview;
use Modules\Performance\Support\QuestionnaireRosterSeats;
use Modules\Performance\Support\ReviewTemplateAuthorizer;

/** Invoked only inside the launcher's locked confirmer/cycle transaction. */
final class LaunchConfirmedQuestionnaireRoster
{
    public function __construct(private readonly QuestionnaireRosterPreview $preview, private readonly QuestionnaireRosterSeats $seats, private readonly ReviewTemplateAuthorizer $authorizer, private readonly AuditTrail $audit) {}

    public function handle(Organization $org, Membership $actor, int $cycleId, int $rosterId, int $versionId, \stdClass $roster, \stdClass $frozen): int
    {
        if ((int) $frozen->template_version_id !== $versionId) {
            $this->invalid('Choose the published questionnaire confirmed for this roster.');
        }
        $preview = $this->preview->handle($org, $actor, $versionId, substr((string) $roster->as_of, 0, 10), (string) $roster->scope, $roster->subject_id === null ? null : (int) $roster->subject_id, (bool) $roster->include_descendants, (string) $frozen->mode);
        if (! hash_equals($preview['fingerprint'], (string) $roster->preview_hash)) {
            $this->invalid('Review roster changed. Refresh the preview.');
        }
        /** @var array<string,array{kind:string,id:int|null,manager_id:int|null,selection:array<string,mixed>,seats:list<array{role:string,reviewer_employee_id:int,reviewer_membership_id:int,performance_weight:string,development_weight:string}>}> $snapshot */
        $snapshot = json_decode((string) $frozen->snapshot, true, 512, JSON_THROW_ON_ERROR);
        if (count($snapshot) !== count($preview['targets']) || array_diff_key($preview['targets'], $snapshot) !== []) {
            $this->invalid('Review roster changed. Refresh the preview.');
        }
        $employees = [];
        $targets = [];
        $assignmentSets = [];
        foreach ($preview['targets'] as $key => $row) {
            $saved = $snapshot[$key];
            $seats = $this->seats->seats($preview['roles'], $row['kind'], $row['kind'] === 'employee' ? $row['id'] : null, $row['manager_id'], $saved['selection'], $preview['accounts'], $preview['representatives']);
            if ($saved['kind'] !== $row['kind'] || $saved['id'] !== $row['id'] || $saved['manager_id'] !== $row['manager_id'] || $saved['seats'] != $seats) {
                $this->invalid('Review roster changed. Refresh the preview.');
            }
            $employee = $row['kind'] === 'employee' ? $row['id'] : null;
            if ($employee !== null) {
                $employees[] = $employee;
            }
            $targets[] = ['organization_id' => $org->id, 'cycle_id' => $cycleId, 'subject_kind' => $row['kind'], 'subject_key' => $key, 'employee_id' => $employee, 'subject_membership_id_at_launch' => $employee === null ? null : ($preview['accounts'][$employee] ?? null), 'team_id' => $row['kind'] === 'team' ? $row['id'] : null, 'unit_id' => $row['kind'] === 'unit' ? $row['id'] : null];
            $assignmentSets[$key] = $seats;
        }
        if (DB::table('review_questionnaire_targets')->where('organization_id', $org->id)->where('cycle_id', $cycleId)->whereIn('subject_key', array_keys($snapshot))->exists()
            || ($employees !== [] && Appraisal::query()->where('organization_id', $org->id)->where('cycle_id', $cycleId)->whereIntegerInRaw('employee_id', $employees)->exists())) {
            $this->invalid('A subject already has a review in this cycle.');
        }
        $manager = $this->authorizer->manager($org, $actor);
        $launchId = (int) DB::table('review_questionnaire_launches')->insertGetId(['organization_id' => $org->id, 'cycle_id' => $cycleId, 'roster_id' => $rosterId, 'template_version_id' => $versionId, 'launched_by' => $manager->id, 'launched_at' => now()]);
        foreach (array_chunk($targets, 100) as $chunk) {
            DB::table('review_questionnaire_targets')->insert(array_map(static fn (array $target): array => $target + ['launch_id' => $launchId], $chunk));
        }
        $targetIds = DB::table('review_questionnaire_targets')->where('organization_id', $org->id)->where('launch_id', $launchId)->pluck('id', 'subject_key');
        $assignments = [];
        foreach ($assignmentSets as $key => $seats) {
            foreach ($seats as $seat) {
                $assignments[] = $seat + ['organization_id' => $org->id, 'target_id' => (int) $targetIds->get($key), 'assigned_at' => now()];
            }
        }
        foreach (array_chunk($assignments, 100) as $chunk) {
            DB::table('review_questionnaire_assignments')->insert($chunk);
        }
        $this->audit->record($org, $manager, 'performance.questionnaire.launched', 'review_questionnaire_launch', $launchId, ['cycle_id' => $cycleId, 'roster_id' => $rosterId, 'template_version_id' => $versionId, 'targets' => count($targets)]);

        return $launchId;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['launch' => __($message)]);
    }
}
