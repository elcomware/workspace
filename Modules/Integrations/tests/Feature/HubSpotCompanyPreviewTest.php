<?php

namespace Modules\Integrations\Tests\Feature;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Integrations\Models\HubSpotConnection;
use Tests\TestCase;

final class HubSpotCompanyPreviewTest extends TestCase
{
    use RefreshDatabase;

    private const string TOKEN = 'https://api.hubspot.com/oauth/2026-09/token';

    private const string COMPANY = 'https://api.hubapi.com/crm/objects/2026-09/companies/54321';

    private const array SCOPES = ['oauth', 'crm.objects.companies.read'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        config([
            'app.url' => 'https://workspace.example.test',
            'integrations-hubspot.company_preview_enabled' => true,
            'integrations-hubspot.client_id' => 'fixture-client',
            'integrations-hubspot.client_secret' => 'fixture-secret',
            'integrations-hubspot.redirect_uri' => 'https://workspace.example.test/integrations/connections/hubspot/callback',
        ]);
    }

    public function test_requires_explicit_company_consent_before_reading_only_one_id(): void
    {
        [$owner, $org] = $this->workspace();
        $base = $this->base($org);
        $this->connection($org, false);
        Http::fake([
            self::TOKEN => Http::response($this->grant()),
            self::TOKEN.'/introspect' => Http::response($this->introspection()),
            self::COMPANY.'?*' => Http::response([
                'id' => '54321', 'archived' => false, 'properties' => [
                    'name' => 'Example Company', 'domain' => 'EXAMPLE.test', 'phone' => 'not-projected',
                ],
                'associations' => ['contacts' => ['names' => ['not-projected']]],
            ]),
        ]);
        $this->actingAs($owner)->getJson($base)->assertOk()->assertJsonPath('companyPreview', 'needs_consent')
            ->assertJsonPath('connectionRevision', null);
        $this->postJson($base.'/company-preview', ['companyId' => '54321', 'connectionRevision' => 5])->assertConflict();
        Http::assertNothingSent();

        [, , $scope] = $this->begin($owner, $base, false);
        $this->assertSame('oauth', $scope);
        Http::assertNothingSent();
    }

    public function test_authorized_consent_and_preview_only_named_company_without_private_payload(): void
    {
        [$owner, $org] = $this->workspace();
        [$otherOwner, $other] = $this->workspace('hubspot-other');
        $base = $this->base($org);
        $this->connection($org, false);
        $this->connection($other, true);
        Http::fake([
            self::TOKEN => Http::response($this->grant()),
            self::TOKEN.'/introspect' => Http::response($this->introspection()),
            self::COMPANY.'?*' => Http::response([
                'id' => '54321', 'archived' => false, 'properties' => [
                    'name' => 'Example Company', 'domain' => 'EXAMPLE.test', 'phone' => 'not-projected',
                ],
                'associations' => ['contacts' => ['names' => ['not-projected']]],
            ]),
        ]);
        [$callback, $cookie, $scope] = $this->begin($owner, $base, true);
        $this->assertSame('oauth crm.objects.companies.read', $scope);
        $this->withCookie((string) config('session.cookie'), $cookie)->get($callback)->assertRedirect("/work/{$org->slug}/integrations");
        $this->getJson($base)->assertOk()->assertJsonPath('companyPreview', 'ready')->assertJsonPath('connectionRevision', 7);
        $this->postJson($base.'/company-preview', ['companyId' => '54321', 'connectionRevision' => 5])->assertConflict();
        $this->postJson($base.'/company-preview', ['companyId' => 'https://example.test', 'connectionRevision' => 7])->assertUnprocessable();
        $this->postJson($this->base($other).'/company-preview', ['companyId' => '54321', 'connectionRevision' => 5])->assertNotFound();
        $this->postJson($base.'/company-preview', ['companyId' => '54321', 'connectionRevision' => 7])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['id' => '54321', 'name' => 'Example Company', 'domain' => 'example.test']);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && str_starts_with($request->url(), self::COMPANY.'?')
            && str_contains($request->url(), 'properties=name%2Cdomain')
            && str_contains($request->url(), 'archived=false')
            && $request->hasHeader('Authorization', 'Bearer fixture-access'));
        $this->assertDatabaseCount('hubspot_connections', 2);
        $this->assertNotSame($owner->id, $otherOwner->id);
    }

    public function test_scope_mismatch_and_disabled_mode_never_enable_preview(): void
    {
        [$owner, $org] = $this->workspace();
        $base = $this->base($org);
        Http::fake([
            self::TOKEN => Http::sequence()->push($this->grant(['oauth']))->push($this->grant([...self::SCOPES, 'crm.objects.contacts.read'])),
        ]);
        config(['integrations-hubspot.company_preview_enabled' => false]);
        $this->actingAs($owner)->postJson($base.'/connect', ['companyPreview' => true])->assertConflict();
        $this->getJson($base)->assertOk()->assertJsonPath('companyPreview', 'not_available');
        Http::assertNothingSent();
        config(['integrations-hubspot.company_preview_enabled' => true]);
        for ($i = 0; $i < 2; $i++) {
            [$callback, $cookie] = $this->begin($owner, $base, true);
            $this->withCookie((string) config('session.cookie'), $cookie)->get($callback)->assertRedirect("/work/{$org->slug}/integrations");
            $this->getJson($base)->assertOk()->assertJsonPath('companyPreview', 'needs_consent');
        }
        Http::assertSentCount(2);
        $this->assertDatabaseHas('hubspot_connections', ['organization_id' => $org->id, 'company_read' => false, 'subject' => null]);
    }

    public function test_roles_expiry_and_revocation_stop_preview_without_retaining_payload(): void
    {
        [$owner, $org] = $this->workspace();
        $base = $this->base($org);
        $member = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        $ordinary = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $ordinary, 'Ordinary', 'member', $member);
        $connection = $this->connection($org, true);
        Http::fake([self::COMPANY.'?*' => Http::response([], 401)]);
        $input = ['companyId' => '54321', 'connectionRevision' => 5];
        $this->actingAs($ordinary)->postJson($base.'/company-preview', $input)->assertForbidden();
        $this->postJson($base.'/connect', ['companyPreview' => true])->assertForbidden();
        $connection->update(['access_expires_at' => now()->addSeconds(9)]);
        $this->actingAs($owner)->getJson($base)->assertOk()->assertJsonPath('companyPreview', 'reconnect_required');
        $this->postJson($base.'/company-preview', $input)->assertConflict();
        $connection->update(['access_expires_at' => now()->subSecond()]);
        $this->actingAs($owner)->postJson($base.'/company-preview', $input)->assertConflict();
        Http::assertNothingSent();
        $connection->update(['access_expires_at' => now()->addMinutes(10)]);
        $this->postJson($base.'/company-preview', $input)->assertConflict();
        Http::assertSentCount(1);
        $this->assertNull($connection->fresh()?->access_token);
        $this->getJson($base)->assertOk()->assertJsonPath('companyPreview', 'reconnect_required');
        $this->postJson($base.'/company-preview', $input)->assertConflict();
        Http::assertSentCount(1);
    }

    public function test_role_loss_during_provider_read_drops_the_result(): void
    {
        [$owner, $org] = $this->workspace();
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        $this->connection($org, true);
        Http::fake([
            self::COMPANY.'?*' => function () use ($actor) {
                DB::table('memberships')->where('id', $actor->id)->update(['status' => 'suspended']);

                return Http::response(['id' => '54321', 'archived' => false, 'properties' => ['name' => 'not-projected']]);
            },
        ]);
        $this->actingAs($owner)->postJson($this->base($org).'/company-preview', ['companyId' => '54321', 'connectionRevision' => 5])
            ->assertForbidden()->assertDontSee('not-projected');
        Http::assertSentCount(1);
    }

    /** @return array{User, Organization} */
    private function workspace(string $slug = 'hubspot-preview'): array
    {
        $owner = User::factory()->create();

        return [$owner, app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic HubSpot office', $slug)];
    }

    private function base(Organization $org): string
    {
        return "/work/{$org->slug}/integrations/connections/hubspot";
    }

    /** @param list<string> $scopes
     * @return array<string, mixed>
     */
    private function grant(array $scopes = self::SCOPES): array
    {
        return ['hub_id' => 123456, 'token_type' => 'Bearer', 'access_token' => 'fixture-access',
            'refresh_token' => 'fixture-refresh', 'expires_in' => 1800, 'scopes' => $scopes];
    }

    /** @return array{active: bool, hub_id: int, client_id: string, scopes: array<int,string>, token_use: string} */
    private function introspection(): array
    {
        return ['active' => true, 'hub_id' => 123456, 'client_id' => 'fixture-client',
            'scopes' => array_reverse(self::SCOPES), 'token_use' => 'access_token'];
    }

    private function connection(Organization $org, bool $companyRead): HubSpotConnection
    {
        return HubSpotConnection::create([
            'organization_id' => $org->id, 'generation' => 5, 'subject' => '123456', 'account_label' => 'HubSpot #123456',
            'access_token' => 'fixture-access', 'refresh_token' => 'fixture-refresh', 'company_read' => $companyRead,
            'access_expires_at' => now()->addMinutes(10), 'verified_at' => now(),
        ]);
    }

    /** @return array{string, string, string} */
    private function begin(User $user, string $base, bool $companyPreview): array
    {
        $response = $this->actingAs($user)->postJson($base.'/connect', ['companyPreview' => $companyPreview])->assertOk();
        $url = $response->json('authorizationUrl');
        $this->assertIsString($url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertIsString($query['state']);
        $this->assertIsString($query['scope']);
        $cookie = $response->getCookie((string) config('session.cookie'));
        $this->assertNotNull($cookie);

        return ['/integrations/connections/hubspot/callback?'.http_build_query(['state' => $query['state'], 'code' => 'fixture-code']), $cookie->getValue(), $query['scope']];
    }
}
