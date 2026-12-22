<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Integrations\Actions\EnqueueOutboxEvent;
use Modules\Integrations\Actions\RecordSyncEvent;
use Modules\Integrations\Actions\RegisterIntegration;
use Modules\Integrations\Models\Integration;
use Modules\Reporting\Actions\RunReport;
use Modules\Reporting\Models\Report;
use Modules\Reporting\Services\ReportSourceRegistry;

it('enforces secret references, sync deduplication, quarantine, and outbox idempotency', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Tech Org', 'tech-org');
    $membership = $org->memberships()->sole();

    $register = app(RegisterIntegration::class);
    expect(fn () => $register->handle($org, $membership, 'slack', 'Primary Slack', 'xoxb-plaintext-secret'))
        ->toThrow(InvalidArgumentException::class);

    $integration = $register->handle($org, $membership, 'slack', 'Primary Slack', 'vault://workspace/slack-bot');
    expect($integration)->toBeInstanceOf(Integration::class);

    $sync = app(RecordSyncEvent::class);
    $first = $sync->handle($org, $integration, 'evt-1', 'inbound', 'message.created', 'failed', 'timeout');
    expect($first->attempts)->toBe(1)->and($first->status)->toBe('retrying');

    foreach (range(2, RecordSyncEvent::MAX_ATTEMPTS) as $attempt) {
        $updated = $sync->handle($org, $integration, 'evt-1', 'inbound', 'message.created', 'failed', 'timeout');
        expect($updated->id)->toBe($first->id)->and($updated->attempts)->toBe($attempt);
    }

    $first->refresh();
    expect($first->status)->toBe('quarantined')->and($first->next_attempt_at)->toBeNull();

    $delivered = $sync->handle($org, $integration, 'evt-2', 'outbound', 'task.synced', 'delivered');
    $duplicate = $sync->handle($org, $integration, 'evt-2', 'outbound', 'task.synced', 'failed', 'late_retry');
    expect($duplicate->id)->toBe($delivered->id)->and($duplicate->status)->toBe('delivered');

    $outbox = app(EnqueueOutboxEvent::class);
    $eventKey = '11111111-1111-4111-8111-111111111111';
    $o1 = $outbox->handle($org, 'invoice.posted', ['invoice_id' => 1], $eventKey);
    $o2 = $outbox->handle($org, 'invoice.posted', ['invoice_id' => 1], $eventKey);
    expect($o2->id)->toBe($o1->id);

    $outsider = User::factory()->create();
    $this->actingAs($outsider)->get('/work/tech-org/integrations')->assertNotFound();

    $this->actingAs($owner)
        ->get('/work/tech-org/integrations')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('integrations/index')
            ->where('stats.integrations', 1)
            ->where('stats.quarantined', 1)
            ->where('stats.pendingOutbox', 1));
});

it('executes reports strictly against whitelisted server sources', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Report Org', 'report-org');
    $membership = $org->memberships()->sole();

    $this->actingAs($owner)
        ->post('/work/report-org/reporting', [
            'name' => 'Unsafe report',
            'source' => 'select * from users',
            'chart_type' => 'bar',
            'scope' => 'organization',
        ])
        ->assertSessionHasErrors('source');

    $this->actingAs($owner)
        ->post('/work/report-org/reporting', [
            'name' => 'Pipeline overview',
            'source' => 'sales_pipeline',
            'chart_type' => 'bar',
            'scope' => 'organization',
        ])
        ->assertRedirect();

    $report = Report::query()->sole();
    $result = app(RunReport::class)->handle($org, $membership, $report);
    expect($result['run']->status)->toBe('completed')->and($result['series'])->toBeArray();

    $registry = app(ReportSourceRegistry::class);
    foreach (array_keys(ReportSourceRegistry::SOURCES) as $sourceKey) {
        expect($registry->aggregate($org, $sourceKey))->toBeArray();
    }

    $this->actingAs($owner)
        ->get('/work/report-org/reporting')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('reporting/index')
            ->has('overview')
            ->missing('reports')
            ->missing('runs'));
});
