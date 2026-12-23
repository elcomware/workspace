<?php

namespace Modules\Integrations\Services\Google;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use LogicException;
use Modules\Integrations\Jobs\DeliverPersonalCalendarOccurrence;

final class EnqueuePersonalCalendarOccurrence
{
    public function __construct(
        private readonly PersonalCalendarActivation $activation,
        private readonly StagePersonalCalendarEvent $stage,
    ) {}

    /** Explicit opt-in for one exact occurrence revision. Never queues an entire series. */
    public function enqueue(Organization $organization, User $actor, int $occurrence, int $version, int $generation): void
    {
        $this->activation->requireEnabled();
        $settings = config('queue.connections.personal_calendar_database');
        if (! is_array($settings) || ($settings['driver'] ?? null) !== 'database'
            || ($settings['connection'] ?? null) !== null || ($settings['after_commit'] ?? null) !== false
            || ($settings['queue'] ?? null) !== 'personal-calendar') {
            throw new LogicException('Personal calendar delivery requires the transactional local queue connection.');
        }

        DB::transaction(function () use ($organization, $actor, $occurrence, $version, $generation): void {
            $this->activation->requireEnabled();
            $outbox = $this->stage->stage($organization, $actor, $occurrence, $version, $generation, true);
            $this->activation->requireEnabled();
            // Same default DB and immediate insertion: outbox + queue row commit or roll back together.
            // No actor/model/token/payload serialization; duplicate queue receipts are harmless.
            Queue::connection('personal_calendar_database')->pushOn('personal-calendar', new DeliverPersonalCalendarOccurrence($outbox));
        }, 3);
    }
}
