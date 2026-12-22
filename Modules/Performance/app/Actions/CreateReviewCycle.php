<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Strategy\AnnualTargets;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\RatingBand;
use Modules\Performance\Models\ReviewCycle;

final class CreateReviewCycle
{
    /** @var array<int, array{label: string, min: string, max: string}> */
    private const array DEFAULT_BANDS = [
        ['label' => 'Needs improvement', 'min' => '0.000000', 'max' => '59.999999'],
        ['label' => 'Meets expectations', 'min' => '60.000000', 'max' => '84.999999'],
        ['label' => 'Exceeds expectations', 'min' => '85.000000', 'max' => '150.000000'],
    ];

    public function __construct(private readonly AuditTrail $audit, private readonly AnnualTargets $targets) {}

    /** @param array{name: string, annual_plan_id: int, starts: string, ends: string, status: string} $data */
    public function handle(Organization $organization, Membership $actor, array $data): ReviewCycle
    {
        if (! $this->targets->annualPlanExists($organization->id, $data['annual_plan_id'])) {
            throw ValidationException::withMessages(['annual_plan_id' => __('Selected annual plan does not belong to this organisation.')]);
        }

        $starts = Carbon::parse($data['starts'])->toDateString();
        $ends = Carbon::parse($data['ends'])->toDateString();
        if ($ends < $starts) {
            throw ValidationException::withMessages(['ends' => __('End date must be on or after start date.')]);
        }

        return DB::transaction(function () use ($organization, $actor, $data, $starts, $ends): ReviewCycle {
            $cycle = ReviewCycle::create([
                'organization_id' => $organization->id,
                'name' => trim($data['name']),
                'annual_plan_id' => $data['annual_plan_id'],
                'starts' => $starts,
                'ends' => $ends,
                'status' => trim($data['status']),
            ]);

            foreach (self::DEFAULT_BANDS as $band) {
                RatingBand::create([
                    'organization_id' => $organization->id,
                    'cycle_id' => $cycle->id,
                    'label' => $band['label'],
                    'minimum' => $band['min'],
                    'maximum' => $band['max'],
                ]);
            }

            $this->audit->record($organization, $actor, 'performance.cycle.created', 'review_cycle', $cycle->id, [
                'name' => $cycle->name,
            ]);

            return $cycle;
        });
    }
}
