<?php

namespace Modules\Support\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Delivery\ClientProjects;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Support\Models\Thread;

final class CreateThread
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly ClientProjects $projects,
    ) {}

    /** @param array{project_id: int, subject: string, visibility: string} $data */
    public function handle(Organization $organization, Membership $actor, array $data): Thread
    {
        if ($this->projects->find($organization->id, $data['project_id']) === null) {
            throw ValidationException::withMessages(['project_id' => 'Selected project does not belong to this organisation.']);
        }

        $visibility = in_array($data['visibility'], ['internal', 'client'], true) ? $data['visibility'] : 'internal';

        return DB::transaction(function () use ($organization, $actor, $data, $visibility): Thread {
            $thread = Thread::create([
                'organization_id' => $organization->id,
                'project_id' => $data['project_id'],
                'subject' => trim($data['subject']),
                'visibility' => $visibility,
            ]);

            $this->audit->record($organization, $actor, 'support.thread.created', 'thread', $thread->id, [
                'project_id' => $thread->project_id,
                'visibility' => $thread->visibility,
            ]);

            return $thread;
        });
    }
}
