<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Services\MovePreview;

final class RescheduleTasks
{
    public function __construct(private MovePreview $preview, private AuditTrail $audit) {}

    /** Called with project lock held. The client cannot alter the proposed dates or undo snapshot. */
    public function apply(Organization $org, Membership $actor, Project $project, string $token, bool $undo): void
    {
        try {
            $payload = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            throw ValidationException::withMessages(['move' => 'Invalid preview.']);
        }
        if (($payload['project'] ?? null) !== $project->id || ($payload['expires'] ?? 0) < now()->timestamp || $project->stage === 'Complete') {
            throw ValidationException::withMessages(['move' => 'The preview expired or the project is closed.']);
        }
        $project->load(['tasks' => fn ($q) => $q->lockForUpdate(), 'tasks.dependencies' => fn ($q) => $q->lockForUpdate()]);
        $expected = $payload['snapshot'];
        $changes = $payload['changes'];
        if ($undo) {
            foreach ($changes as $id => $dates) {
                $changes[$id] = [$expected[$id][0], $expected[$id][1]];
                [$expected[$id][0],$expected[$id][1]] = $dates;
            }
        }
        if ($expected !== $this->preview->snapshot($project)) {
            throw ValidationException::withMessages(['move' => 'Schedule changed. Refresh and preview again.']);
        }
        foreach ($project->tasks as $task) {
            if (! isset($changes[$task->id])) {
                continue;
            }
            [$start,$end] = $changes[$task->id];
            $details = $task->work_details ?? [];
            $details['baseline'] ??= [$task->starts?->toDateString() ?? $task->ends?->toDateString() ?? $project->starts->toDateString(), $task->ends?->toDateString() ?? $task->starts?->toDateString() ?? $project->starts->toDateString()];
            $details['history'][] = ['by' => (string) $actor->id, 'at' => today()->toDateString(), 'message' => $undo ? 'Schedule restored' : 'Rescheduled from timeline'];
            $task->forceFill(['starts' => $start, 'ends' => $end, 'work_details' => $details])->save();
        }
        $this->audit->record($org, $actor, $undo ? 'delivery.schedule.restored' : 'delivery.schedule.moved', 'project', $project->id, ['dates' => $changes]);
    }
}
