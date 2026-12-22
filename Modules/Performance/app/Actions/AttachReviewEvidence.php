<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\Appraisal;
use Modules\Performance\Models\GoalEvidence;
use Modules\Performance\Support\ReviewFlow;

final class AttachReviewEvidence
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @param array{goal_id: int, note: string, reference: string|null, shared: bool} $data */
    public function handle(Organization $organization, Membership $actor, Appraisal $appraisal, array $data, ?UploadedFile $file): GoalEvidence
    {
        if (! ReviewFlow::isActive($appraisal)) {
            throw ValidationException::withMessages(['note' => __('Evidence can only be added while feedback is open.')]);
        }
        $goal = $appraisal->goals()->whereKey($data['goal_id'])->first();
        if ($goal === null) {
            throw ValidationException::withMessages(['goal_id' => __('Choose one of this review’s objectives.')]);
        }

        $path = $file?->store('performance/evidence/'.$organization->id, 'local');

        $evidence = GoalEvidence::create([
            'organization_id' => $organization->id,
            'goal_id' => $goal->id,
            'file_id' => null,
            'submitted_by' => $actor->id,
            'comment' => trim($data['note']),
            'reference' => $data['reference'] !== null && trim($data['reference']) !== '' ? trim($data['reference']) : null,
            'shared' => $data['shared'],
            'attachment_path' => $path === false ? null : $path,
            'attachment_name' => $file?->getClientOriginalName(),
        ]);

        $this->audit->record($organization, $actor, 'performance.evidence.attached', 'goal_evidence', $evidence->id, [
            'appraisal_id' => $appraisal->id,
        ]);

        return $evidence;
    }
}
