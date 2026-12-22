<?php

namespace Modules\Integrations\Tests\Feature;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class GitHubCiTest extends TestCase
{
    use RefreshDatabase;

    private ?string $temporaryKey = null;

    protected function tearDown(): void
    {
        if ($this->temporaryKey !== null) {
            unlink($this->temporaryKey);
        }
        parent::tearDown();
    }

    public function test_pilot_is_off_by_default_and_cannot_probe_other_workspaces_or_repositories(): void
    {
        [$owner, $organization, $url] = $this->organization();
        Http::preventStrayRequests();
        Http::fake();
        $this->actingAs($owner)->getJson($url)->assertOk()->assertExactJson(['configured' => false]);
        $this->postJson($url, ['sha' => str_repeat('a', 40)])->assertOk()->assertExactJson(['state' => 'not_configured', 'runUrl' => null]);

        $this->binding($organization);
        $member = User::factory()->create();
        $actor = Membership::query()->where('organization_id', $organization->id)->sole();
        app(OrganizationProvisioning::class)->addMember($organization, $member, 'Ordinary', 'member', $actor);
        $this->actingAs($member)->postJson($url, ['sha' => str_repeat('a', 40)])->assertForbidden();
        $this->actingAs($owner)->postJson($url, ['sha' => 'main'])->assertUnprocessable();
        $this->postJson($url, ['sha' => str_repeat('a', 40), 'repository' => 'elsewhere'])->assertUnprocessable();
        $other = app(OrganizationProvisioning::class)->bootstrap($owner, 'Other office', 'other-office');
        $this->postJson('/work/'.$other->slug.'/integrations/github/ci', ['sha' => str_repeat('a', 40)])
            ->assertOk()->assertExactJson(['state' => 'not_configured', 'runUrl' => null]);
        Http::assertNothingSent();
    }

    public function test_pilot_checks_exact_commit_latest_run_with_ephemeral_minimum_permissions(): void
    {
        [$owner, $organization, $url] = $this->organization();
        $public = $this->binding($organization);
        $sha = str_repeat('a', 40);
        $old = $this->fixtureRun(201, 19, $sha, 'completed', 'success');
        $latest = $this->fixtureRun(202, 20, $sha, 'in_progress', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/app/installations/22' => function (Request $request) use ($public) {
                $jwt = substr($request->header('Authorization')[0], 7);
                [$header, $payload, $signature] = explode('.', $jwt);
                $this->assertSame('RS256', json_decode(base64_decode($header), true)['alg']);
                $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
                $this->assertSame('11', $claims['iss']);
                $this->assertLessThanOrEqual(600, $claims['exp'] - $claims['iat']);
                $this->assertSame(1, openssl_verify($header.'.'.$payload, base64_decode(strtr($signature, '-_', '+/')), $public, OPENSSL_ALGO_SHA256));

                return Http::response($this->installation());
            },
            'https://api.github.com/app/installations/22/access_tokens' => function (Request $request) {
                $this->assertSame(['repository_ids' => [44], 'permissions' => ['actions' => 'read']], $request->data());

                return Http::response($this->token(), 201);
            },
            'https://api.github.com/repos/fixture-org/repo-one/actions/workflows/55/runs*' => function (Request $request) use ($sha, $old, $latest) {
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
                $this->assertSame(['head_sha' => $sha, 'per_page' => '100'], $query);
                $this->assertTrue($request->hasHeader('Authorization', 'Bearer synthetic-installation-token'));

                return Http::response(['total_count' => 2, 'workflow_runs' => [$old, $latest]]);
            },
            'https://api.github.com/repos/fixture-org/repo-one' => Http::response($this->repository()),
        ]);

        $this->actingAs($owner)->postJson($url, ['sha' => $sha])->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['state' => 'running', 'runUrl' => 'https://github.com/fixture-org/repo-one/actions/runs/202']);
        Http::assertSentCount(4);
    }

    public function test_external_mismatch_and_changed_local_binding_fail_closed(): void
    {
        [$owner, $organization, $url] = $this->organization();
        $this->binding($organization);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/app/installations/22' => Http::sequence()
                ->push(array_replace($this->installation(), ['repository_selection' => 'all']))
                ->push($this->installation()),
            'https://api.github.com/app/installations/22/access_tokens' => Http::response($this->token(), 201),
            'https://api.github.com/repos/fixture-org/repo-one/actions/workflows/55/runs*' => function () {
                config(['integrations-github-ci.bindings' => []]);

                return Http::response(['total_count' => 1, 'workflow_runs' => [$this->fixtureRun(201, 20, str_repeat('a', 40), 'completed', 'success')]]);
            },
            'https://api.github.com/repos/fixture-org/repo-one' => Http::response($this->repository()),
        ]);

        $this->actingAs($owner)->postJson($url, ['sha' => str_repeat('a', 40)])->assertOk()->assertExactJson(['state' => 'unavailable', 'runUrl' => null]);
        Http::assertSentCount(1);
        $this->postJson($url, ['sha' => str_repeat('a', 40)])->assertOk()->assertExactJson(['state' => 'unavailable', 'runUrl' => null]);
        Http::assertSentCount(5);
    }

    public function test_status_distinguishes_pass_failure_no_run_and_unusable_provider_results(): void
    {
        [$owner, $organization, $url] = $this->organization();
        $this->binding($organization);
        $sha = str_repeat('b', 40);
        $passed = $this->fixtureRun(301, 18, $sha, 'completed', 'success');
        $failedRerun = array_replace($passed, ['run_attempt' => 2, 'conclusion' => 'failure']);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/app/installations/22' => Http::response($this->installation()),
            'https://api.github.com/app/installations/22/access_tokens' => Http::response($this->token(), 201),
            'https://api.github.com/repos/fixture-org/repo-one/actions/workflows/55/runs*' => Http::sequence()
                ->push(['total_count' => 1, 'workflow_runs' => [$passed]])
                ->push(['total_count' => 2, 'workflow_runs' => [$failedRerun, $passed]])
                ->push(['total_count' => 0, 'workflow_runs' => []])
                ->push(['total_count' => 101, 'workflow_runs' => [$passed]])
                ->push(['total_count' => 1, 'workflow_runs' => [array_replace($passed, ['head_sha' => str_repeat('c', 40)])]])
                ->pushStatus(429),
            'https://api.github.com/repos/fixture-org/repo-one' => Http::response($this->repository()),
        ]);
        $this->actingAs($owner);
        foreach (['passed', 'failed', 'no_run', 'unavailable', 'unavailable', 'unavailable'] as $state) {
            $this->postJson($url, ['sha' => $sha])->assertOk()->assertExactJson([
                'state' => $state,
                'runUrl' => in_array($state, ['passed', 'failed'], true)
                    ? 'https://github.com/fixture-org/repo-one/actions/runs/301' : null,
            ]);
        }
        Http::assertSentCount(24);
    }

    public function test_suspended_provider_and_revoked_workspace_membership_stop_further_requests(): void
    {
        [$owner, $organization, $url] = $this->organization();
        $this->binding($organization);
        $attempt = 0;
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/app/installations/22' => function () use ($organization, &$attempt) {
                if (++$attempt === 1) {
                    return Http::response(array_replace($this->installation(), ['suspended_at' => now()->toIso8601String()]));
                }
                Membership::query()->where('organization_id', $organization->id)->update(['status' => 'suspended']);

                return Http::response($this->installation());
            },
        ]);
        $this->actingAs($owner)->postJson($url, ['sha' => str_repeat('b', 40)])->assertOk()
            ->assertExactJson(['state' => 'unavailable', 'runUrl' => null]);
        $this->postJson($url, ['sha' => str_repeat('b', 40)])->assertForbidden();
        Http::assertSentCount(2);
    }

    public function test_key_file_is_bounded_and_rejects_inline_credentials_without_provider_traffic(): void
    {
        [$owner, $organization, $url] = $this->organization();
        $this->binding($organization);
        $file = config('integrations-github-ci.private_key_file');
        $this->assertIsString($file);
        $this->assertStringNotContainsString('BEGIN PRIVATE KEY', serialize(config('integrations-github-ci')));
        Http::preventStrayRequests();
        Http::fake();
        file_put_contents($file, str_repeat('x', 32769));
        $this->actingAs($owner)->postJson($url, ['sha' => str_repeat('a', 40)])->assertOk()
            ->assertExactJson(['state' => 'unavailable', 'runUrl' => null]);
        config(['integrations-github-ci.private_key_file' => '-----BEGIN PRIVATE KEY-----']);
        $this->getJson($url)->assertOk()->assertExactJson(['configured' => false]);
        Http::assertNothingSent();
    }

    /** @return array{User,Organization,string} */
    private function organization(): array
    {
        $owner = User::factory()->create();
        $organization = app(OrganizationProvisioning::class)->bootstrap($owner, 'Test Studio', 'test-studio');

        return [$owner, $organization, '/work/test-studio/integrations/github/ci'];
    }

    private function binding(Organization $organization): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($key);
        openssl_pkey_export($key, $pem);
        $details = openssl_pkey_get_details($key);
        $this->assertNotFalse($details);
        $file = tempnam(sys_get_temp_dir(), 'synthetic-github-key-');
        $this->assertNotFalse($file);
        $this->temporaryKey = $file;
        $this->assertNotFalse(file_put_contents($file, $pem));
        config([
            'integrations-github-ci.enabled' => true,
            'integrations-github-ci.private_key_file' => $file,
            'integrations-github-ci.bindings' => [$organization->id => [
                'app_id' => 11, 'installation_id' => 22, 'account_id' => 33, 'repository_id' => 44, 'workflow_id' => 55,
                'owner' => 'fixture-org', 'repository' => 'repo-one',
            ]],
        ]);

        return $details['key'];
    }

    /** @return array<string,mixed> */
    private function installation(): array
    {
        return ['id' => 22, 'app_id' => 11, 'target_id' => 33, 'target_type' => 'Organization', 'repository_selection' => 'selected', 'suspended_at' => null,
            'account' => ['id' => 33, 'type' => 'Organization', 'login' => 'fixture-org']];
    }

    /** @return array<string,mixed> */
    private function repository(): array
    {
        return ['id' => 44, 'name' => 'repo-one', 'owner' => ['id' => 33, 'login' => 'fixture-org']];
    }

    /** @return array<string,mixed> */
    private function token(): array
    {
        return ['token' => 'synthetic-installation-token', 'expires_at' => now()->addHour()->toIso8601String(), 'permissions' => ['actions' => 'read', 'metadata' => 'read']];
    }

    /** @return array<string,mixed> */
    private function fixtureRun(int $id, int $number, string $sha, string $status, ?string $conclusion): array
    {
        return ['id' => $id, 'run_number' => $number, 'run_attempt' => 1, 'workflow_id' => 55, 'head_sha' => $sha,
            'status' => $status, 'conclusion' => $conclusion, 'repository' => ['id' => 44]];
    }
}
