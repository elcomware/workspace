<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\Appraisal;

final class AcknowledgeReviewResult
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, Appraisal $appraisal): Appraisal
    {
        if ($appraisal->phase !== 'Released') {
            throw ValidationException::withMessages(['review' => __('Only a released result can be acknowledged.')]);
        }
        $appraisal->forceFill(['phase' => 'Acknowledged', 'acknowledged_at' => now()])->save();
        $this->audit->record($organization, $actor, 'performance.result.acknowledged', 'appraisal', $appraisal->id);

        return $appraisal;
    }
}
