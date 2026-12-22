<?php

namespace Modules\Strategy\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\IndicatorSourcePeriod;
use Modules\Strategy\Models\Measurement;

/** Serialize manual writes with source configuration; callers retain their role checks and audit event. */
final class RecordManualIndicatorReading
{
    public function handle(Organization $organization, Membership $actor, int $indicatorId, string $date, string $value, string $note, bool $clearEvidence = false): Measurement
    {
        $date = Carbon::parse($date)->toDateString();

        return DB::transaction(function () use ($organization, $actor, $indicatorId, $date, $value, $note, $clearEvidence): Measurement {
            Indicator::query()->where('organization_id', $organization->id)->whereKey($indicatorId)->lockForUpdate()->firstOrFail();
            if (IndicatorSourcePeriod::query()->where('organization_id', $organization->id)->where('indicator_id', $indicatorId)
                ->where('source', '<>', 'manual')->whereDate('period_start', '<=', $date)->whereDate('period_end', '>=', $date)->exists()) {
                throw ValidationException::withMessages(['date' => __('This date uses a configured result source. Record evidence in that source instead.')]);
            }

            $payload = ['actual' => $value, 'note' => $note, 'recorded_by' => $actor->id, 'recorded_at' => now()];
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
