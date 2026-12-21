<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\ProjectBaseline;
use Modules\Delivery\Models\ProjectForecast;

final class RecordForecast
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param  array{
     *     measured_on: string,
     *     estimated_cost: string|float|int,
     *     estimated_finish: string,
     *     quality_score: string|float|int,
     *     explanation: string,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, ProjectBaseline $baseline, array $data): ProjectForecast
    {
        if ($baseline->organization_id !== $organization->id) {
            abort(404);
        }

        $quality = (float) $data['quality_score'];
        if ($quality < 0 || $quality > 100) {
            throw ValidationException::withMessages(['quality_score' => 'Quality score must be between 0 and 100.']);
        }

        $measuredOn = Carbon::parse($data['measured_on'])->toDateString();

        return DB::transaction(function () use ($organization, $actor, $baseline, $data, $measuredOn, $quality): ProjectForecast {
            $forecast = ProjectForecast::query()->updateOrCreate(
                [
                    'organization_id' => $organization->id,
                    'baseline_id' => $baseline->id,
                    'measured_on' => $measuredOn,
                ],
                [
                    'estimated_cost' => number_format((float) $data['estimated_cost'], 4, '.', ''),
                    'estimated_finish' => Carbon::parse($data['estimated_finish'])->toDateString(),
                    'quality_score' => number_format($quality, 4, '.', ''),
                    'explanation' => trim($data['explanation']),
                ],
            );

            $this->audit->record($organization, $actor, 'delivery.forecast.recorded', 'project_forecast', $forecast->id, [
                'baseline_id' => $baseline->id,
                'measured_on' => $measuredOn,
            ]);

            return $forecast;
        });
    }
}
