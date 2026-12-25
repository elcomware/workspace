<?php

namespace Modules\Finance\Services;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\HostedCheckoutCaptureObservation;

/** Bounded durable completed-observation recovery; no provider network or payment inference. */
final class ProviderCaptureCompletionRecovery
{
    public function remember(int $organizationId, int $reservationId, ProviderCaptureCompletion $state): void
    {
        DB::transaction(function () use ($organizationId, $reservationId, $state): void {
            if (Organization::query()->whereKey($organizationId)->lockForUpdate()->first() === null) {
                return;
            }
            $observation = HostedCheckoutCaptureObservation::query()->where('organization_id', $organizationId)->where('reservation_id', $reservationId)->first(['id']);
            if ($observation === null) {
                return;
            }
            $state = in_array($state, [ProviderCaptureCompletion::Unavailable, ProviderCaptureCompletion::AwaitingProvider], true) ? ProviderCaptureCompletion::RetryRequired : $state;
            $query = DB::table('provider_capture_completion_states')->where('organization_id', $organizationId)->where('observation_id', $observation->id);
            $prior = $query->lockForUpdate()->first();
            if ($state === ProviderCaptureCompletion::RetryRequired && $prior !== null && in_array($prior->state, ['settled', 'settled_delivery_held', 'fulfilled', 'observed_needs_review'], true)) {
                // A concurrent stale retry marker must not displace a completed/held result.
                return;
            }
            $attempts = min(100, (int) ($prior->attempts ?? 0) + 1);
            $query->updateOrInsert(['organization_id' => $organizationId, 'observation_id' => $observation->id], [
                'state' => $state->value, 'attempts' => $attempts, 'last_attempt_at' => now(),
                'retry_after' => $state === ProviderCaptureCompletion::RetryRequired ? now()->addMinutes(min(60, 2 ** min(5, $attempts))) : null,
            ]);
        });
    }

    /** @return list<array{organizationId:int,reservationId:int}> */
    public function due(int $limit): array
    {
        if (DB::getDriverName() !== 'pgsql' || config('finance-provider-capture.enabled') !== true || config('finance-provider-capture.automatic_finalize') !== true || $limit < 1 || $limit > 50) {
            return [];
        }
        $rows = DB::table('hosted_checkout_capture_observations as o')
            ->leftJoin('provider_capture_completion_states as s', fn ($j) => $j->on('s.organization_id', '=', 'o.organization_id')->on('s.observation_id', '=', 'o.id'))
            ->where('o.observed_at', '<=', now()->subMinutes(2))
            ->where(fn ($q) => $q->whereNull('s.id')->orWhere(fn ($retry) => $retry->where('s.state', 'retry_required')->where('s.attempts', '<', 10)->where('s.retry_after', '<=', now())))
            ->orderBy('o.id')->limit($limit)->get(['o.organization_id', 'o.reservation_id']);

        return array_values($rows->map(fn ($row): array => ['organizationId' => (int) $row->organization_id, 'reservationId' => (int) $row->reservation_id])->all());
    }
}
