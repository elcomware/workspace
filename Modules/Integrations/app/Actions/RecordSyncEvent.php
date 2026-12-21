<?php

namespace Modules\Integrations\Actions;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Integrations\Models\Integration;
use Modules\Integrations\Models\SyncEvent;

final class RecordSyncEvent
{
    public const int MAX_ATTEMPTS = 5;

    /**
     * Deduplicates provider deliveries by (organization_id, integration_id, external_key, direction).
     * Applies bounded retries and quarantines persistent failures.
     */
    public function handle(
        Organization $organization,
        Integration $integration,
        string $externalKey,
        string $direction,
        string $topic,
        string $outcome = 'pending',
        ?string $errorCode = null,
    ): SyncEvent {
        if ($integration->organization_id !== $organization->id) {
            throw new InvalidArgumentException('Integration does not belong to the active organisation.');
        }

        if (! in_array($direction, ['inbound', 'outbound'], true)) {
            throw new InvalidArgumentException("Invalid sync direction: {$direction}.");
        }

        if (! in_array($outcome, ['pending', 'delivered', 'failed'], true)) {
            throw new InvalidArgumentException("Invalid sync outcome: {$outcome}.");
        }

        return DB::transaction(function () use ($organization, $integration, $externalKey, $direction, $topic, $outcome, $errorCode): SyncEvent {
            $existing = SyncEvent::query()
                ->where('organization_id', $organization->id)
                ->where('integration_id', $integration->id)
                ->where('external_key', trim($externalKey))
                ->where('direction', $direction)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if ($existing->status === 'delivered') {
                    return $existing;
                }

                $attempts = $existing->attempts + ($outcome === 'failed' ? 1 : 0);
                if ($outcome === 'delivered') {
                    $existing->update([
                        'status' => 'delivered',
                        'next_attempt_at' => null,
                        'error_code' => null,
                    ]);
                } elseif ($outcome === 'failed') {
                    $quarantined = $attempts >= self::MAX_ATTEMPTS;
                    $existing->update([
                        'attempts' => $attempts,
                        'status' => $quarantined ? 'quarantined' : 'retrying',
                        'next_attempt_at' => $quarantined ? null : now()->addMinutes(2 ** min($attempts, 6)),
                        'error_code' => $errorCode !== null ? substr(trim($errorCode), 0, 64) : 'delivery_failed',
                    ]);
                }

                return $existing->refresh();
            }

            $attempts = $outcome === 'failed' ? 1 : ($outcome === 'delivered' ? 1 : 0);
            $status = match ($outcome) {
                'delivered' => 'delivered',
                'failed' => 'retrying',
                default => 'pending',
            };

            return SyncEvent::create([
                'organization_id' => $organization->id,
                'integration_id' => $integration->id,
                'external_key' => trim($externalKey),
                'direction' => $direction,
                'topic' => trim($topic),
                'attempts' => $attempts,
                'status' => $status,
                'next_attempt_at' => $outcome === 'failed' ? now()->addMinutes(2) : null,
                'error_code' => $outcome === 'failed' ? ($errorCode !== null ? substr(trim($errorCode), 0, 64) : 'delivery_failed') : null,
            ]);
        });
    }
}
