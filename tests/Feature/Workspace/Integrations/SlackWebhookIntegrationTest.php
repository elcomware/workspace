<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Access\Actions\BootstrapOrganization;

it('configures a Slack destination without sending or exposing the credential', function () {
    Http::preventStrayRequests();
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Slack QA', 'slack-qa');
    $url = 'https://hooks.slack.com/services/TTEST/BTEST/SYNTHETICTEST';
    $this->actingAs($owner)->putJson('/work/slack-qa/integrations/slack/configuration', ['destination' => '#qa', 'webhook_url' => $url])->assertOk()->assertJsonPath('state', 'configured')->assertJsonMissing(['webhook_url' => $url]);
    expect(DB::table('slack_webhook_connections')->where('organization_id', $org->id)->value('webhook_url'))->not->toBe($url);
    $this->get('/work/slack-qa/integrations')->assertOk()->assertDontSee($url);
    Http::assertNothingSent();
});

it('rejects spoofed webhook hosts and sends a confirmed test only once', function () {
    Http::preventStrayRequests();
    $owner = User::factory()->create();
    app(BootstrapOrganization::class)->handle($owner, 'Slack QA', 'slack-qa');
    $this->actingAs($owner)->putJson('/work/slack-qa/integrations/slack/configuration', ['destination' => '#qa', 'webhook_url' => 'https://hooks.slack.com.example.invalid/services/T/B/X'])->assertUnprocessable();
    $url = 'https://hooks.slack.com/services/TTEST/BTEST/SYNTHETICTEST';
    Http::fake([$url => Http::response('ok', 200)]);
    $generation = $this->putJson('/work/slack-qa/integrations/slack/configuration', ['destination' => '#qa', 'webhook_url' => $url])->assertOk()->json('generation');
    $attempt = ['attempt' => (string) Str::uuid(), 'generation' => $generation, 'confirmed' => false];
    $this->postJson('/work/slack-qa/integrations/slack/tests', $attempt)->assertUnprocessable();
    Http::assertNothingSent();
    $attempt['confirmed'] = true;
    $this->postJson('/work/slack-qa/integrations/slack/tests', $attempt)->assertSuccessful();
    $this->postJson('/work/slack-qa/integrations/slack/tests', $attempt)->assertSuccessful();
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->url() === $url && $request['text'] === 'Workspace Slack connection test.');
});

it('never retries an ambiguous result and rejects a stale configuration', function () {
    $owner = User::factory()->create();
    app(BootstrapOrganization::class)->handle($owner, 'Slack Retry', 'slack-retry');
    $base = '/work/slack-retry/integrations/slack';
    $url = 'https://hooks.slack.com/services/TTEST/BTEST/SYNTHETICTEST';
    Http::preventStrayRequests();
    Http::fake([$url => Http::response('synthetic upstream failure', 503)]);
    $generation = $this->actingAs($owner)->putJson($base.'/configuration', ['destination' => '#qa', 'webhook_url' => $url])->assertOk()->json('generation');
    $attempt = ['attempt' => (string) Str::uuid(), 'generation' => $generation, 'confirmed' => true];
    $this->postJson($base.'/tests', $attempt)->assertOk()->assertExactJson(['state' => 'unknown']);
    $this->postJson($base.'/tests', $attempt)->assertOk()->assertExactJson(['state' => 'unknown']);
    Http::assertSentCount(1);
    $this->deleteJson($base.'/configuration')->assertOk()->assertJsonPath('state', 'not_configured');
    $attempt['attempt'] = (string) Str::uuid();
    $this->postJson($base.'/tests', $attempt)->assertConflict();
    Http::assertSentCount(1);
    $outsider = User::factory()->create();
    $this->actingAs($outsider)->getJson($base.'/configuration')->assertNotFound();
    $this->actingAs($outsider)->putJson($base.'/configuration', ['destination' => '#qa', 'webhook_url' => $url])->assertNotFound();
    Http::assertSentCount(1);
});

it('does not let a previous test receipt verify a replacement webhook', function () {
    $owner = User::factory()->create();
    app(BootstrapOrganization::class)->handle($owner, 'Slack Rotate', 'slack-rotate');
    $base = '/work/slack-rotate/integrations/slack';
    $url = 'https://hooks.slack.com/services/TTEST/BTEST/SYNTHETICTEST';
    Http::preventStrayRequests();
    Http::fake([$url => Http::response('ok', 200)]);
    $this->actingAs($owner);
    $first = $this->putJson($base.'/configuration', ['destination' => '#qa', 'webhook_url' => $url])->assertOk()->json('generation');
    $attempt = ['attempt' => (string) Str::uuid(), 'generation' => $first, 'confirmed' => true];
    $this->postJson($base.'/tests', $attempt)->assertOk()->assertExactJson(['state' => 'delivered']);
    $next = $this->putJson($base.'/configuration', ['destination' => '#new', 'webhook_url' => $url])->assertOk()->json('generation');
    $attempt['generation'] = $next;
    $this->postJson($base.'/tests', $attempt)->assertConflict();
    Http::assertSentCount(1);
});

it('keeps native connection actions and references from ordinary members', function () {
    Http::preventStrayRequests();
    $owner = User::factory()->create();
    $dir = app(OrganizationProvisioning::class);
    $org = $dir->bootstrap($owner, 'Slack Members', 'slack-members');
    $member = User::factory()->create();
    $dir->addMember($org, $member, 'Ordinary', 'member', $org->memberships()->sole());
    $this->actingAs($member)->getJson('/work/slack-members/integrations/slack/configuration')->assertForbidden();
    $this->putJson('/work/slack-members/integrations/slack/configuration', ['destination' => '#qa', 'webhook_url' => 'https://hooks.slack.com/services/T/B/TEST'])->assertForbidden();
    $this->postJson('/work/slack-members/integrations/slack/tests', ['attempt' => (string) Str::uuid(), 'generation' => 1, 'confirmed' => true])->assertForbidden();
    $this->deleteJson('/work/slack-members/integrations/slack/configuration')->assertForbidden();
    Http::assertNothingSent();
});
