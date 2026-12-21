<?php

namespace Modules\Integrations\Actions;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Integrations\Models\OutboxEvent;

final class EnqueueOutboxEvent
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(
        Organization $organization,
        string $topic,
        array $payload,
        ?string $eventKey = null,
    ): OutboxEvent {
        $key = $eventKey !== null && trim($eventKey) !== '' ? trim($eventKey) : (string) Str::uuid();

        return DB::transaction(function () use ($organization, $topic, $payload, $key): OutboxEvent {
            $existing = OutboxEvent::query()
                ->where('organization_id', $organization->id)
                ->where('event_key', $key)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            return OutboxEvent::create([
                'organization_id' => $organization->id,
                'topic' => trim($topic),
                'event_key' => $key,
                'payload' => $payload,
                'queued_at' => now(),
                'delivered_at' => null,
            ]);
        });
    }
}
