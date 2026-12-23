<?php

namespace Modules\Integrations\Jobs;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Modules\Integrations\Services\Google\CreatePersonalCalendarDestination;
use Modules\Integrations\Services\Google\PersonalCalendarActivation;
use Throwable;

final class CreatePersonalCalendar implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 45;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $provisionId) {}

    public function handle(PersonalCalendarActivation $activation, CreatePersonalCalendarDestination $worker): void
    {
        if (! $activation->enabled()) {
            return;
        }
        $owner = DB::table('personal_calendar_provisions as p')
            ->join('personal_google_calendar_connections as grants', fn ($join) => $join->on('grants.id', 'p.connection_id')->on('grants.organization_id', 'p.organization_id'))
            ->join('memberships as members', fn ($join) => $join->on('members.id', 'grants.membership_id')->on('members.organization_id', 'grants.organization_id'))
            ->where('p.id', $this->provisionId)->where('p.state', 'ready')->first(['p.organization_id', 'p.generation', 'members.user_id']);
        if ($owner === null) {
            return;
        }
        $organization = Organization::query()->find((int) $owner->organization_id);
        $actor = User::query()->find((int) $owner->user_id);
        if (! $organization instanceof Organization || ! $actor instanceof User) {
            return;
        }

        try {
            $worker->create($organization, $actor, (int) $owner->generation, $this->provisionId);
        } catch (Throwable) {
            // Durable state decides whether explicit retry is safe. Never serialize provider secrets into failed_jobs.
        }
    }
}
