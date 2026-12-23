<?php

namespace Modules\Strategy\Actions;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\IndicatorSourcePeriod;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Policies\StrategyPolicy;

/** Serialize manual writes with source configuration; recheck the caller’s scope before recording. */
final class RecordManualIndicatorReading
{
    public function __construct(private readonly AccessControl $access, private readonly StrategyPolicy $policy) {}

    public function handle(Organization $organization, Membership $actor, int $indicatorId, string $date, string $value, string $note, bool $clearEvidence = false, string $scope = 'kpi'): Measurement
    {
        $date = Carbon::parse($date)->toDateString();

        return DB::transaction(function () use ($organization, $actor, $indicatorId, $date, $value, $note, $clearEvidence, $scope): Measurement {
            $indicator = Indicator::query()->where('organization_id', $organization->id)->whereKey($indicatorId)->lockForUpdate()->firstOrFail();
            $user = $actor->user()->firstOrFail();
            $member = $this->access->activeMembership($user, $organization);
            abort_unless($member !== null && $member->id === $actor->id, 403);
            $allowed = match ($scope) {
                'kpi' => $this->policy->recordMeasurement($user, $organization, $member, $indicator),
                'goal' => $indicator->objective()->where('organization_id', $organization->id)->where('owner_id', $member->id)->exists()
                    || $this->access->hasPermission($user, $organization, 'strategy.manage'),
                'csv' => $this->policy->manage($user, $organization),
                default => false,
            };
            abort_unless($allowed, 403);
            if (IndicatorSourcePeriod::query()->where('organization_id', $organization->id)->where('indicator_id', $indicatorId)
                ->where('source', '<>', 'manual')->whereDate('period_start', '<=', $date)->whereDate('period_end', '>=', $date)->exists()) {
                throw ValidationException::withMessages(['date' => __('This date uses a configured result source. Record evidence in that source instead.')]);
            }

            $year = substr($date, 0, 4);
            if (IndicatorSourcePeriod::query()->where('organization_id', $organization->id)->where('indicator_id', $indicatorId)
                ->where('reducer', 'ratio')->whereDate('period_start', '>=', $year.'-01-01')->whereDate('period_end', '<=', $year.'-12-31')->exists()) {
                throw ValidationException::withMessages(['date' => __('Ratio results need a separate indicator from scalar readings.')]);
            }

            $payload = ['actual' => $value, 'note' => $note, 'recorded_by' => $member->id, 'recorded_at' => now()];
            if ($clearEvidence) {
                $payload['evidence_id'] = null;
            }

            $existing = Measurement::query()->where('organization_id', $organization->id)->where('indicator_id', $indicatorId)->whereDate('period_end', $date)->first();
            if ($existing !== null) {
                $existing->update($payload);

                return $existing;
            }

            return Measurement::create(['organization_id' => $organization->id, 'indicator_id' => $indicatorId, 'period_end' => $date] + $payload);
        });
    }
}
