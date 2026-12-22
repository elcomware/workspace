<?php

namespace Modules\Integrations\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Delivery\PortfolioSnapshot;
use App\Contracts\Delivery\PortfolioTask;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Modules\Integrations\Actions\EnqueueOutboxEvent;
use Modules\Integrations\Actions\RecordSyncEvent;
use Modules\Integrations\Actions\RegisterIntegration;
use Modules\Integrations\Models\ExternalTask;
use Modules\Integrations\Models\Integration;
use Modules\Integrations\Models\OutboxEvent;
use Modules\Integrations\Models\SyncEvent;
use Modules\Integrations\Services\EcosystemData;
use Modules\Integrations\Services\SimulatedChannels;
use Modules\Integrations\Services\SyncEventTable;

final class IntegrationsController extends Controller
{
    public function index(Request $request, Organization $organization, AccessControl $access, PortfolioSnapshot $portfolio, SimulatedChannels $channels, EcosystemData $ecosystem, SyncEventTable $syncEventTable): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $canManage = $access->hasPermission($user, $organization, 'integrations.manage');
        $canReadFinance = $access->hasPermission($user, $organization, 'finance.manage');

        $integrations = $canManage ? Integration::query()
            ->where('organization_id', $organization->id)
            ->orderBy('provider')
            ->orderBy('name')
            ->get()
            ->map(static fn (Integration $i): array => [
                'id' => $i->id,
                'provider' => $i->provider,
                'name' => $i->name,
                'status' => $i->status,
            ])->all() : [];

        $syncEvents = $canManage ? SyncEvent::query()
            ->where('organization_id', $organization->id)
            ->with('integration:id,name,provider')
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(static fn (SyncEvent $e): array => [
                'id' => $e->id,
                'integration_name' => $e->integration->name ?? '—',
                'provider' => $e->integration->provider ?? '—',
                'external_key' => $e->external_key,
                'direction' => $e->direction,
                'topic' => $e->topic,
                'attempts' => $e->attempts,
                'status' => $e->status,
                'error_code' => $e->error_code,
            ])->all() : [];

        $taskRows = [];
        foreach ($canManage ? $portfolio->portfolio($organization->id)->tasks : [] as $task) {
            /** @var PortfolioTask $task */
            $taskRows[$task->id] = $task;
        }

        $externalTasks = $canManage ? ExternalTask::query()
            ->where('organization_id', $organization->id)
            ->with(['integration:id,name,provider'])
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(static fn (ExternalTask $l): array => [
                'id' => $l->id,
                'integration_name' => $l->integration->name ?? '—',
                'task_title' => ($taskRows[$l->task_id] ?? null)->title ?? '—',
                'task_status' => ($taskRows[$l->task_id] ?? null)->status ?? '—',
                'external_id' => $l->external_id,
                'synced_at' => $l->synced_at->toDateTimeString(),
            ])->all() : [];

        $outboxEvents = $canManage ? OutboxEvent::query()
            ->where('organization_id', $organization->id)
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(static fn (OutboxEvent $e): array => [
                'id' => $e->id,
                'topic' => $e->topic,
                'event_key' => $e->event_key,
                'queued_at' => $e->queued_at->toDateTimeString(),
                'delivered_at' => $e->delivered_at?->toDateTimeString(),
            ])->all() : [];

        $tasks = [];
        foreach ($taskRows as $task) {
            $tasks[] = ['id' => $task->id, 'title' => $task->title];
        }
        usort($tasks, static fn (array $a, array $b): int => strcmp($a['title'], $b['title']));
        $tasks = array_slice($tasks, 0, 100);

        return Inertia::render('integrations/index', [
            'organization' => ['id' => $organization->id, 'name' => $organization->name, 'slug' => $organization->slug],
            'canManage' => $canManage,
            'providers' => RegisterIntegration::ALLOWED_PROVIDERS,
            'integrations' => $integrations,
            'syncEvents' => $syncEvents,
            'externalTasks' => $externalTasks,
            'outboxEvents' => $outboxEvents,
            'tasks' => $tasks,
            'channels' => $canManage ? $channels->forOrganization($organization) : [],
            'syncLogTable' => $canManage ? $syncEventTable->forOrganization($organization, $request) : null,
            'ecosystem' => fn (): array => $ecosystem->forOrganization($organization, $canReadFinance),
            'stats' => [
                'integrations' => count($integrations),
                'active' => count(array_filter($integrations, static fn (array $i): bool => $i['status'] === 'active')),
                'quarantined' => count(array_filter($syncEvents, static fn (array $e): bool => $e['status'] === 'quarantined')),
                'pendingOutbox' => count(array_filter($outboxEvents, static fn (array $e): bool => $e['delivered_at'] === null)),
            ],
        ]);
    }

    public function storeIntegration(Request $request, Organization $organization, AccessControl $access, RegisterIntegration $action): RedirectResponse
    {
        $membership = $this->membership($request);
        $user = $request->user();
        abort_unless($user instanceof User && $access->hasPermission($user, $organization, 'integrations.manage'), 403);

        $request->validate([
            'provider' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:100'],
            'secret_reference' => ['required', 'string', 'max:240'],
            'status' => ['nullable', 'string', 'in:active,paused,disabled'],
        ]);

        try {
            $action->handle(
                $organization,
                $membership,
                $request->string('provider')->toString(),
                $request->string('name')->toString(),
                $request->string('secret_reference')->toString(),
                $request->filled('status') ? $request->string('status')->toString() : 'active',
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['secret_reference' => $e->getMessage()]);
        }

        return back()->with('status', 'Integration registered.');
    }

    public function storeSyncEvent(Request $request, Organization $organization, AccessControl $access, RecordSyncEvent $action): RedirectResponse
    {
        $membership = $this->membership($request);
        $user = $request->user();
        abort_unless($user instanceof User && $access->hasPermission($user, $organization, 'integrations.manage'), 403);

        $request->validate([
            'integration_id' => ['required', 'integer'],
            'external_key' => ['required', 'string', 'max:180'],
            'direction' => ['required', 'string', 'in:inbound,outbound'],
            'topic' => ['required', 'string', 'max:96'],
            'outcome' => ['required', 'string', 'in:pending,delivered,failed'],
            'error_code' => ['nullable', 'string', 'max:64'],
        ]);

        $integration = Integration::query()
            ->where('organization_id', $organization->id)
            ->findOrFail($request->integer('integration_id'));

        $action->handle(
            $organization,
            $integration,
            $request->string('external_key')->toString(),
            $request->string('direction')->toString(),
            $request->string('topic')->toString(),
            $request->string('outcome')->toString(),
            $request->filled('error_code') ? $request->string('error_code')->toString() : null,
        );

        return back()->with('status', 'Sync event recorded.');
    }

    public function storeOutbox(Request $request, Organization $organization, AccessControl $access, EnqueueOutboxEvent $action): RedirectResponse
    {
        $membership = $this->membership($request);
        $user = $request->user();
        abort_unless($user instanceof User && $access->hasPermission($user, $organization, 'integrations.manage'), 403);

        $request->validate([
            'topic' => ['required', 'string', 'max:120'],
            'event_key' => ['nullable', 'uuid'],
            'summary' => ['nullable', 'string', 'max:500'],
        ]);

        $action->handle(
            $organization,
            $request->string('topic')->toString(),
            ['summary' => $request->filled('summary') ? $request->string('summary')->toString() : 'Manual outbox event'],
            $request->filled('event_key') ? $request->string('event_key')->toString() : null,
        );

        return back()->with('status', 'Outbox event queued.');
    }

    public function linkTask(Request $request, Organization $organization, AccessControl $access, PortfolioSnapshot $portfolio): RedirectResponse
    {
        $membership = $this->membership($request);
        $user = $request->user();
        abort_unless($user instanceof User && $access->hasPermission($user, $organization, 'integrations.manage'), 403);

        $request->validate([
            'integration_id' => ['required', 'integer'],
            'task_id' => ['required', 'integer'],
            'external_id' => ['required', 'string', 'max:160'],
        ]);

        $integration = Integration::query()
            ->where('organization_id', $organization->id)
            ->findOrFail($request->integer('integration_id'));
        $taskId = $request->integer('task_id');
        $known = array_filter($portfolio->portfolio($organization->id)->tasks, static fn (PortfolioTask $t): bool => $t->id === $taskId);
        abort_if($known === [], 404);

        ExternalTask::create([
            'organization_id' => $organization->id,
            'integration_id' => $integration->id,
            'task_id' => $taskId,
            'external_id' => $request->string('external_id')->toString(),
            'synced_at' => now(),
        ]);

        return back()->with('status', 'External task linked.');
    }

    public function toggleChannel(Request $request, Organization $organization, string $provider, AccessControl $access, SimulatedChannels $channels): RedirectResponse
    {
        $membership = $this->membership($request);
        $user = $request->user();
        abort_unless($user instanceof User && $access->hasPermission($user, $organization, 'integrations.manage'), 403);
        abort_unless(array_key_exists($provider, SimulatedChannels::PROVIDERS), 404);

        $enabled = $channels->toggle($organization, $membership, $provider);
        Inertia::flash('toast', ['type' => 'success', 'message' => SimulatedChannels::PROVIDERS[$provider].($enabled ? ' simulation enabled' : ' simulation disabled')]);

        return back();
    }

    public function testChannel(Request $request, Organization $organization, string $provider, AccessControl $access, SimulatedChannels $channels): RedirectResponse
    {
        $this->membership($request);
        $user = $request->user();
        abort_unless($user instanceof User && $access->hasPermission($user, $organization, 'integrations.manage'), 403);
        abort_unless(array_key_exists($provider, SimulatedChannels::PROVIDERS), 404);

        if (! $channels->test($organization, $provider)) {
            return back()->withErrors(['provider' => 'Enable the simulation to run a test.']);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => SimulatedChannels::PROVIDERS[$provider].' test recorded']);

        return back();
    }

    private function membership(Request $request): Membership
    {
        $membership = $request->attributes->get('active_membership');
        abort_unless($membership instanceof Membership, 404);

        return $membership;
    }
}
