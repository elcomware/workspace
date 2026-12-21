<?php

namespace Modules\Integrations\Services;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Str;
use Modules\Integrations\Actions\RecordSyncEvent;
use Modules\Integrations\Actions\RegisterIntegration;
use Modules\Integrations\Models\Integration;
use Modules\Integrations\Models\SyncEvent;

/**
 * The Integrations screen's provider channels. A channel is enabled when the
 * organisation has an active integration for that provider; a test run records
 * an outbound sync event, so the history comes from real rows.
 */
final class SimulatedChannels
{
    /** @var array<string, string> */
    public const array PROVIDERS = [
        'slack' => 'Slack',
        'hubspot' => 'HubSpot',
        'asana' => 'Asana',
        'whatsapp' => 'WhatsApp',
        'github' => 'GitHub',
    ];

    /** @var array<string, string> */
    public const array EXAMPLES = [
        'slack' => 'New enquiry · EW-1042 is ready for discovery.',
        'hubspot' => 'New contact and deal · EW-1042',
        'asana' => 'Schedule kickoff for project EW-206.',
        'whatsapp' => 'Your project team has replied. Open the client space to read the message.',
        'github' => 'Task EW-28 moved to Done.',
    ];

    public const string TEST_TOPIC = 'simulation.test';

    public function __construct(
        private readonly RegisterIntegration $register,
        private readonly RecordSyncEvent $record,
        private readonly AuditTrail $audit,
    ) {}

    /** @return array<string, array{enabled: bool, events: list<array{id: int, at: string, body: string}>}> */
    public function forOrganization(Organization $organization): array
    {
        $integrations = Integration::query()
            ->where('organization_id', $organization->id)
            ->whereIn('provider', array_keys(self::PROVIDERS))
            ->get(['id', 'provider', 'status']);

        $events = SyncEvent::query()
            ->where('organization_id', $organization->id)
            ->whereIn('integration_id', $integrations->pluck('id')->all())
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(300)
            ->get(['id', 'integration_id', 'external_key', 'topic', 'created_at']);

        $out = [];
        foreach (self::PROVIDERS as $key => $name) {
            $mine = $integrations->where('provider', $key);
            $ids = $mine->pluck('id')->all();
            $rows = [];
            foreach ($events->whereIn('integration_id', $ids) as $event) {
                /** @var SyncEvent $event */
                $rows[] = [
                    'id' => $event->id,
                    'at' => $event->created_at?->toIso8601String() ?? '',
                    'body' => $event->topic === self::TEST_TOPIC
                        ? 'Test · '.self::EXAMPLES[$key]
                        : $event->topic.' · '.$event->external_key,
                ];
            }
            $out[$key] = [
                'enabled' => $mine->contains(static fn (Integration $i): bool => $i->status === 'active'),
                'events' => $rows,
            ];
        }

        return $out;
    }

    /** Flips the provider's simulation and returns whether it is now enabled. */
    public function toggle(Organization $organization, Membership $actor, string $provider): bool
    {
        $integration = Integration::query()
            ->where('organization_id', $organization->id)
            ->where('provider', $provider)
            ->orderByRaw("case when status = 'active' then 0 else 1 end")
            ->orderBy('id')
            ->first();

        if (! $integration instanceof Integration) {
            $this->register->handle($organization, $actor, $provider, self::PROVIDERS[$provider], 'env://simulation/'.$provider, 'active');

            return true;
        }

        $enabled = $integration->status !== 'active';
        $integration->forceFill(['status' => $enabled ? 'active' : 'disabled'])->save();
        $this->audit->record($organization, $actor, $enabled ? 'integration.enabled' : 'integration.disabled', 'integration', $integration->id, ['provider' => $provider]);

        return $enabled;
    }

    /** Records a test event; false when the provider's simulation is off. */
    public function test(Organization $organization, string $provider): bool
    {
        $integration = Integration::query()
            ->where('organization_id', $organization->id)
            ->where('provider', $provider)
            ->where('status', 'active')
            ->orderBy('id')
            ->first();

        if (! $integration instanceof Integration) {
            return false;
        }

        $this->record->handle($organization, $integration, 'test-'.Str::uuid(), 'outbound', self::TEST_TOPIC, 'delivered');

        return true;
    }
}
