<?php

namespace Modules\Integrations\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Integrations\Models\Integration;

final class RegisterIntegration
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @var array<int, string> */
    public const array ALLOWED_PROVIDERS = [
        'hubspot',
        'slack',
        'asana',
        'whatsapp',
        'github',
        'webhook',
        'stripe',
        'mail',
    ];

    public function handle(
        Organization $organization,
        Membership $actor,
        string $provider,
        string $name,
        string $secretReference,
        string $status = 'active',
    ): Integration {
        $normalizedProvider = strtolower(trim($provider));
        if (! in_array($normalizedProvider, self::ALLOWED_PROVIDERS, true)) {
            throw new InvalidArgumentException("Unsupported integration provider: {$provider}.");
        }

        $trimmedRef = trim($secretReference);
        if (! preg_match('/^(vault|env|kms|sm|secret):\/\/[A-Za-z0-9._\/:-]{3,220}$/', $trimmedRef)) {
            throw new InvalidArgumentException('Secret reference must use an external scheme (vault://, env://, kms://, sm://, or secret://). Plaintext credentials are not allowed.');
        }

        if (! in_array($status, ['active', 'paused', 'disabled'], true)) {
            throw new InvalidArgumentException("Invalid integration status: {$status}.");
        }

        return DB::transaction(function () use ($organization, $actor, $normalizedProvider, $name, $trimmedRef, $status): Integration {
            $integration = Integration::create([
                'organization_id' => $organization->id,
                'provider' => $normalizedProvider,
                'name' => trim($name),
                'secret_reference' => $trimmedRef,
                'status' => $status,
                'owner_id' => $actor->id,
            ]);

            $this->audit->record(
                $organization,
                $actor,
                'integration.registered',
                'integration',
                $integration->id,
                ['provider' => $normalizedProvider, 'name' => $integration->name],
            );

            return $integration;
        });
    }
}
