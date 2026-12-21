<?php

namespace Modules\Sales\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\PipelineStage;
use Modules\Sales\Models\StageHistory;

final class MoveOpportunityStage
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, Opportunity $opportunity, int $stageId): Opportunity
    {
        return DB::transaction(function () use ($organization, $actor, $opportunity, $stageId): Opportunity {
            $locked = Opportunity::query()
                ->where('organization_id', $organization->id)
                ->whereKey($opportunity->id)
                ->lockForUpdate()
                ->firstOrFail();

            $targetStage = PipelineStage::query()
                ->where('organization_id', $organization->id)
                ->whereKey($stageId)
                ->first();

            if (! $targetStage instanceof PipelineStage) {
                throw ValidationException::withMessages([
                    'stage_id' => 'Target stage does not belong to this organisation.',
                ]);
            }

            if ($locked->stage_id === $targetStage->id) {
                return $locked;
            }

            $previousStageId = $locked->stage_id;
            $now = now();

            StageHistory::query()
                ->where('organization_id', $organization->id)
                ->where('opportunity_id', $locked->id)
                ->whereNull('exited_at')
                ->update(['exited_at' => $now, 'updated_at' => $now]);

            StageHistory::create([
                'organization_id' => $organization->id,
                'opportunity_id' => $locked->id,
                'stage_id' => $targetStage->id,
                'changed_by' => $actor->id,
                'entered_at' => $now,
                'exited_at' => null,
            ]);

            $locked->forceFill(['stage_id' => $targetStage->id])->save();

            $this->audit->record(
                $organization,
                $actor,
                'sales.opportunity.stage_changed',
                'opportunity',
                $locked->id,
                [
                    'from_stage_id' => $previousStageId,
                    'to_stage_id' => $targetStage->id,
                    'stage_name' => $targetStage->name,
                ],
            );

            return $locked;
        });
    }
}
