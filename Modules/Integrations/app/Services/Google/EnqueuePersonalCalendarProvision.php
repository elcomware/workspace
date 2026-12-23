<?php

namespace Modules\Integrations\Services\Google;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use LogicException;
use Modules\Integrations\Jobs\CreatePersonalCalendar;

final class EnqueuePersonalCalendarProvision
{
    public function __construct(private readonly PersonalCalendarActivation $activation, private readonly PersonalCalendarProvisioning $provisions) {}

    public function enqueue(Organization $organization, User $actor, int $generation): void
    {
        $this->activation->requireEnabled();
        $settings = config('queue.connections.personal_calendar_database');
        if (! is_array($settings) || ($settings['driver'] ?? null) !== 'database'
            || ($settings['connection'] ?? null) !== null || ($settings['after_commit'] ?? null) !== false
            || ($settings['queue'] ?? null) !== 'personal-calendar') {
            throw new LogicException('Calendar creation requires the transactional local queue connection.');
        }
        DB::transaction(function () use ($organization, $actor, $generation): void {
            $this->activation->requireEnabled();
            $request = $this->provisions->request($organization, $actor, $generation, true);
            $this->activation->requireEnabled();
            if ($request['state'] === 'ready') {
                Queue::connection('personal_calendar_database')->pushOn('personal-calendar', new CreatePersonalCalendar($request['id']));
            }
        }, 3);
    }
}
