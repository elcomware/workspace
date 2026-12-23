<?php

namespace Modules\Support\Actions;

use App\Contracts\Delivery\ClientContextLock;
use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Contracts\Portal\PortalGrants;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\Numbering\MissingNumberingScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Support\Models\Ticket;

final class CreateTicket
{
    public function __construct(
        private readonly ClientProjects $projects,
        private readonly ClientContextLock $context,
        private readonly PortalGrants $grants,
        private readonly ReferenceNumbers $numbers,
    ) {}

    /**
     * @param  array{
     *     project_id: int,
     *     expected_account_id: int,
     *     access_id: int|null,
     *     assigned_to: int|null,
     *     subject: string,
     *     details: string,
     *     priority: int,
     *     respond_by: string|null,
     * }  $data
     */
    public function handle(Organization $organization, array $data): Ticket
    {
        if ($this->projects->find($organization->id, $data['project_id']) === null) {
            throw ValidationException::withMessages(['project_id' => 'Selected project does not belong to this organisation.']);
        }

        if ($data['access_id'] !== null && ! $this->grants->grantsProject($organization->id, $data['project_id'], $data['access_id'])) {
            throw ValidationException::withMessages(['access_id' => 'Portal access grant does not match this project.']);
        }

        if ($data['assigned_to'] !== null && ! Membership::query()->where('organization_id', $organization->id)->whereKey($data['assigned_to'])->exists()) {
            throw ValidationException::withMessages(['assigned_to' => 'Assigned colleague must belong to this organisation.']);
        }

        try {
            return DB::transaction(function () use ($organization, $data): Ticket {
                if (! $this->context->lockClientContext($organization->id, $data['project_id'], $data['expected_account_id'])) {
                    throw ValidationException::withMessages(['expected_account_id' => __('Client changed. Reload the project and try again.')]);
                }

                return Ticket::create([
                    'organization_id' => $organization->id,
                    'project_id' => $data['project_id'],
                    'reference' => $this->numbers->next($organization->id, 'support_ticket', now()->toDateString()),
                    'access_id' => $data['access_id'],
                    'assigned_to' => $data['assigned_to'],
                    'subject' => trim($data['subject']),
                    'details' => trim($data['details']),
                    'priority' => max(1, min(5, $data['priority'])),
                    'status' => 'open',
                    'respond_by' => $data['respond_by'] !== null && trim($data['respond_by']) !== '' ? Carbon::parse($data['respond_by']) : null,
                    'resolved_at' => null,
                ]);
            });
        } catch (MissingNumberingScope) {
            throw ValidationException::withMessages(['reference' => __('Choose a support numbering pattern without a scope.')]);
        }
    }
}
