<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Services\QuestionnaireRosterPreview;
use Modules\Performance\Support\QuestionnaireRosterSeats;
use Modules\Performance\Support\ReviewTemplateAuthorizer;

final class ConfirmQuestionnaireRoster
{
    public function __construct(private readonly ReviewTemplateAuthorizer $authorizer, private readonly QuestionnaireRosterPreview $preview, private readonly QuestionnaireRosterSeats $seats, private readonly AuditTrail $audit) {}

    /** @param array<string,array<string,mixed>> $requested */
    public function handle(Organization $org, Membership $actor, int $versionId, string $date, string $scope, ?int $id, bool $descendants, string $mode, string $fingerprint, ?int $previousId, array $requested): int
    {
        $this->authorizer->manager($org, $actor);

        return DB::transaction(function () use ($org, $actor, $versionId, $date, $scope, $id, $descendants, $mode, $fingerprint, $previousId, $requested): int {
            Membership::query()->where('organization_id', $org->id)->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $manager = $this->authorizer->manager($org, $actor);
            $preview = $this->preview->handle($org, $actor, $versionId, $date, $scope, $id, $descendants, $mode);
            if (! hash_equals($preview['fingerprint'], $fingerprint) || count($requested) !== count($preview['targets']) || array_diff_key($preview['targets'], $requested) !== []) {
                $this->invalid();
            }
            $snapshot = [];
            foreach ($preview['targets'] as $key => $row) {
                $selection = $requested[$key];
                if (isset($selection['override_reason']) && is_string($selection['override_reason'])) {
                    $selection['override_reason'] = trim($selection['override_reason']);
                }
                ksort($selection);
                $snapshot[$key] = ['kind' => $row['kind'], 'id' => $row['id'], 'manager_id' => $row['manager_id'], 'selection' => $selection, 'seats' => $this->seats->seats($preview['roles'], $row['kind'], $row['kind'] === 'employee' ? $row['id'] : null, $row['manager_id'], $selection, $preview['accounts'], $preview['representatives'])];
            }
            $hash = hash('sha256', json_encode([$fingerprint, $manager->id, $previousId, $snapshot], JSON_THROW_ON_ERROR));
            $latest = DB::table('review_roster_proposals')->where('organization_id', $org->id)->where('confirmed_by', $manager->id)->where('preview_hash', $fingerprint)->orderByDesc('id')->first();
            if ($latest !== null && hash_equals((string) $latest->confirmation_hash, $hash)) {
                return (int) $latest->id;
            }
            if (($latest === null ? null : (int) $latest->id) !== $previousId) {
                $this->invalid();
            }
            $this->authorizer->manager($org, $actor);
            $proposal = (int) DB::table('review_roster_proposals')->insertGetId(['organization_id' => $org->id, 'scope' => $scope, 'subject_id' => $id, 'as_of' => $date, 'include_descendants' => $scope === 'unit' && $descendants, 'preview_hash' => $fingerprint, 'confirmation_hash' => $hash, 'confirmed_by' => $manager->id, 'previous_id' => $previousId]);
            DB::table('review_questionnaire_roster_snapshots')->insert(['organization_id' => $org->id, 'proposal_id' => $proposal, 'template_version_id' => $versionId, 'mode' => $mode, 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);
            $this->audit->record($org, $manager, 'performance.roster_confirmed', 'review_roster_proposal', $proposal, ['scope' => $scope, 'subject_id' => $id, 'template_version_id' => $versionId, 'mode' => $mode, 'targets' => count($snapshot), 'previous_id' => $previousId]);

            return $proposal;
        }, 3);
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['roster' => __('Review roster changed. Refresh the preview.')]);
    }
}
