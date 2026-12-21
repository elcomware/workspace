<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Task;
use Modules\Delivery\Models\TimeEntry;

final class LogTimeEntry
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param  array{worked_on: string, minutes: int, billable: bool}  $data
     */
    public function handle(Organization $organization, Membership $actor, Task $task, array $data): TimeEntry
    {
        if ($task->organization_id !== $organization->id) {
            abort(404);
        }

        if ($data['minutes'] < 1 || $data['minutes'] > 1440) {
            throw ValidationException::withMessages(['minutes' => 'Logged minutes must be between 1 and 1440.']);
        }

        return DB::transaction(function () use ($organization, $actor, $task, $data): TimeEntry {
            $entry = TimeEntry::create([
                'organization_id' => $organization->id,
                'task_id' => $task->id,
                'member_id' => $actor->id,
                'worked_on' => Carbon::parse($data['worked_on'])->toDateString(),
                'minutes' => $data['minutes'],
                'billable' => $data['billable'],
                'approval_id' => null,
            ]);

            $this->audit->record($organization, $actor, 'delivery.time.logged', 'time_entry', $entry->id, [
                'task_id' => $task->id,
                'minutes' => $entry->minutes,
            ]);

            return $entry;
        });
    }
}
