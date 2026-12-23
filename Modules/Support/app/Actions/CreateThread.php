<?php

namespace Modules\Support\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Delivery\ClientContextLock;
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
        private readonly ClientContextLock $context,
    ) {}

    /** @param array{project_id: int, expected_account_id?: int|null, subject: string, visibility: string} $data */
    public function handle(Organization $organization, Membership $actor, array $data): Thread
    {
        if ($this->projects->find($organization->id, $data['project_id']) === null) {
            throw ValidationException::withMessages(['project_id' => 'Selected project does not belong to this organisation.']);
        }

        $visibility = in_array($data['visibility'], ['internal', 'client'], true) ? $data['visibility'] : 'internal';

        return DB::transaction(function () use ($organization, $actor, $data, $visibility): Thread {
            if ($visibility === 'client' && ! $this->context->lockClientContext($organization->id, $data['project_id'], $data['expected_account_id'] ?? 0)) {
                throw ValidationException::withMessages(['expected_account_id' => __('Client changed. Reload the project and try again.')]);
            }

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
