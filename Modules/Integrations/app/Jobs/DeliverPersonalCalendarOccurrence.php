<?php

namespace Modules\Integrations\Jobs;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Modules\Integrations\Services\Google\DeliverPersonalCalendarEvent;
use Modules\Integrations\Services\Google\PersonalCalendarActivation;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class DeliverPersonalCalendarOccurrence implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 45;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $outboxId) {}

    public function handle(PersonalCalendarActivation $activation, DeliverPersonalCalendarEvent $worker): void
    {
        if (! $activation->enabled()) {
            return;
        }
        $owner = DB::table('personal_calendar_outbox as jobs')
            ->join('personal_calendar_event_maps as maps', 'maps.id', '=', 'jobs.map_id')
            ->join('personal_google_calendar_connections as grants', static function ($join): void {
                $join->on('grants.id', '=', 'maps.connection_id')->on('grants.organization_id', '=', 'maps.organization_id');
            })
            ->join('memberships as members', static function ($join): void {
                $join->on('members.id', '=', 'grants.membership_id')->on('members.organization_id', '=', 'grants.organization_id');
            })
            ->where('jobs.id', $this->outboxId)->where('jobs.state', 'pending')
            ->first(['maps.organization_id', 'members.user_id']);
        if ($owner === null) {
            return;
        }
        $organization = Organization::query()->find((int) $owner->organization_id);
        $actor = User::query()->find((int) $owner->user_id);
        if (! $organization instanceof Organization || ! $actor instanceof User) {
            return;
        }

        // Discovery is not authorization; deliver rechecks actor, owner, version, grant and lease locally.
        try {
            $worker->deliver($organization, $actor, $this->outboxId, $activation->requireEnabled(...));
        } catch (HttpExceptionInterface $error) {
            if (! in_array($error->getStatusCode(), [404, 409], true)) {
                throw new RuntimeException('Personal calendar delivery interrupted.');
            }
        } catch (Throwable) {
            // Preserve the durable lease and report a generic failure without provider details.
            throw new RuntimeException('Personal calendar delivery interrupted.');
        }
    }
}
