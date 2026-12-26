<?php

namespace Modules\Integrations\Services\HubSpot;

use App\Contracts\Access\AccessControl;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Modules\Integrations\Models\HubSpotConnection;

final class HubSpotCompanyPreview
{
    public const int MIN_TOKEN_SECONDS = 10;

    public function __construct(private readonly AccessControl $access, private readonly HubSpotOAuth $oauth) {}

    /** @return array{id: string, name: string|null, domain: string|null} */
    public function read(Organization $organization, int $userId, string $id, int $generation): array
    {
        $connection = $this->current($organization, $userId, $generation);
        $token = $connection->access_token;
        abort_unless(is_string($token), 409);

        try {
            $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(7)->withToken($token)
                ->get('https://api.hubapi.com/crm/objects/2026-09/companies/'.rawurlencode($id), [
                    'properties' => 'name,domain',
                    'archived' => 'false',
                ]);
        } catch (ConnectionException) {
            abort(503);
        }

        // Do not project any result for a now-suspended actor, changed account,
        // or disabled feature, even if their prior request has already completed.
        $this->current($organization, $userId, $generation);
        if (in_array($response->status(), [401, 403], true)) {
            HubSpotConnection::query()->where('organization_id', $organization->id)->where('generation', $generation)
                ->update(['access_token' => null, 'access_expires_at' => now()]);
            abort(409);
        }

        abort_if($response->status() === 404, 404);
        abort_unless($response->successful(), 503);
        abort_unless($response->json('id') === $id && $response->json('archived') === false, 404);

        $name = $response->json('properties.name');
        $domain = $response->json('properties.domain');
        $label = is_string($name) ? trim(mb_substr(preg_replace('/\p{C}+/u', '', $name) ?? '', 0, 200)) : '';

        return [
            'id' => $id,
            'name' => $label !== '' ? $label : null,
            'domain' => is_string($domain) && strlen($domain) <= 253
                && filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
                ? strtolower($domain) : null,
        ];
    }

    private function current(Organization $organization, int $userId, int $generation): HubSpotConnection
    {
        $user = User::query()->find($userId);
        abort_unless($user instanceof User && $this->access->hasPermission($user, $organization, 'integrations.manage')
            && $this->access->hasPermission($user, $organization, 'sales.accounts.view'), 403);
        abort_unless($this->oauth->companyPreviewEnabled(), 409);
        $connection = HubSpotConnection::query()->where('organization_id', $organization->id)->first();
        abort_unless($connection instanceof HubSpotConnection && $connection->generation === $generation && $connection->company_read
            && $connection->subject !== null && $connection->access_expires_at?->greaterThan(now()->addSeconds(self::MIN_TOKEN_SECONDS)) === true, 409);

        return $connection;
    }
}
