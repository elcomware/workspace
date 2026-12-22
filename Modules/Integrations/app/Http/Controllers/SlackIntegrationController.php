<?php

namespace Modules\Integrations\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Integrations\Models\SlackWebhookConnection;
use Modules\Integrations\Models\SlackWebhookTest;
use Modules\Integrations\Services\SlackIncomingWebhook;

final class SlackIntegrationController extends Controller
{
    public function __construct(private readonly AccessControl $access, private readonly AuditTrail $audit) {}

    private function actor(Request $request, Organization $organization): Membership
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $user = User::query()->findOrFail($user->id);
        $member = $this->access->activeMembership($user, $organization);
        abort_unless($member instanceof Membership && $this->access->hasPermission($user, $organization, 'integrations.manage'), 403);

        return $member;
    }

    /** @param array<string, string|int|null> $data */
    private function respond(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'private, no-store']);
    }

    public function status(Request $request, Organization $organization): JsonResponse
    {
        $this->actor($request, $organization);
        $connection = SlackWebhookConnection::query()->where('organization_id', $organization->id)->first();
        $last = $connection === null ? null : SlackWebhookTest::query()->where('organization_id', $organization->id)->where('connection_id', $connection->id)->where('generation', $connection->generation)->latest('id')->first();

        return $this->respond(['state' => $connection?->webhook_url === null ? 'not_configured' : 'configured', 'destination' => $connection?->webhook_url === null ? null : $connection->destination, 'generation' => $connection?->generation, 'lastTest' => $last?->state === 'sending' ? 'unknown' : $last?->state]);
    }

    public function configure(Request $request, Organization $organization): JsonResponse
    {
        $this->actor($request, $organization);
        $url = $request->input('webhook_url');
        $label = $request->input('destination');
        if (! is_string($url) || ! SlackIncomingWebhook::accepts($url) || ! is_string($label) || preg_match('/\A#[a-z0-9_-]{1,80}\z/D', $label) !== 1) {
            return $this->respond(['message' => 'Enter a Slack incoming webhook URL and destination label.'], 422);
        }
        DB::transaction(function () use ($request, $organization, $url, $label): void {
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $actor = $this->actor($request, $organization);
            $connection = SlackWebhookConnection::query()->firstOrNew(['organization_id' => $organization->id]);
            $connection->fill(['webhook_url' => $url, 'destination' => trim($label), 'generation' => ($connection->exists ? $connection->generation : 0) + 1])->save();
            $this->audit->record($organization, $actor, 'integration.slack_configured', 'slack_webhook_connection', $connection->id);
        });

        return $this->status($request, $organization);
    }

    public function disconnect(Request $request, Organization $organization): JsonResponse
    {
        $this->actor($request, $organization);
        DB::transaction(function () use ($request, $organization): void {
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $actor = $this->actor($request, $organization);
            $connection = SlackWebhookConnection::query()->where('organization_id', $organization->id)->first();
            if ($connection !== null) {
                $connection->fill(['webhook_url' => null, 'destination' => '', 'generation' => $connection->generation + 1])->save();
                $this->audit->record($organization, $actor, 'integration.slack_disconnected', 'slack_webhook_connection', $connection->id);
            }
        });

        return $this->status($request, $organization);
    }

    public function test(Request $request, Organization $organization, SlackIncomingWebhook $transport): JsonResponse
    {
        $this->actor($request, $organization);
        $attempt = $request->input('attempt');
        $generation = $request->input('generation');
        if (! is_string($attempt) || ! Str::isUuid($attempt) || ! is_int($generation) || $request->input('confirmed') !== true) {
            return $this->respond(['message' => 'Confirm the Slack test first.'], 422);
        }
        // Claim a durable one-use receipt, then release the lock before the bounded request.
        $claim = DB::transaction(function () use ($request, $organization, $attempt, $generation): array {
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $actor = $this->actor($request, $organization);
            $existing = SlackWebhookTest::query()->where('organization_id', $organization->id)->where('attempt', $attempt)->first();
            if ($existing !== null) {
                abort_unless($existing->generation === $generation, 409);

                return ['receipt' => $existing, 'url' => null];
            }
            $connection = SlackWebhookConnection::query()->where('organization_id', $organization->id)->first();
            abort_unless($connection !== null && $connection->generation === $generation && $connection->webhook_url !== null, 409);
            $receipt = SlackWebhookTest::query()->create(['organization_id' => $organization->id, 'connection_id' => $connection->id, 'actor_id' => $actor->id, 'generation' => $generation, 'attempt' => $attempt, 'state' => 'sending']);
            $this->audit->record($organization, $actor, 'integration.slack_test_claimed', 'slack_webhook_test', $receipt->id);

            return ['receipt' => $receipt, 'url' => $connection->webhook_url];
        });
        $receipt = $claim['receipt'];
        if ($claim['url'] !== null) {
            $state = $transport->test($claim['url']);
            SlackWebhookTest::query()->whereKey($receipt->id)->where('state', 'sending')->update(['state' => $state]);
            $receipt->refresh();
        }

        return $this->respond(['state' => $receipt->state === 'sending' ? 'unknown' : $receipt->state]);
    }
}
