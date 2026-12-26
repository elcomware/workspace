<?php

namespace Modules\Portal\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Delivery\ClientProjects;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Portal\Models\PortalAccess;
use Modules\Portal\Services\PortalGrantEligibility;

final readonly class RevokeClientProjectAccess
{
    public function __construct(private AccessControl $access, private ClientProjects $projects, private PortalGrantEligibility $eligibility, private RevokePortalAccess $revoke) {}

    public function handle(Organization $organization, Membership $actor, int $client, int $grant, string $reason): void
    {
        DB::transaction(function () use ($organization, $actor, $client, $grant, $reason): void {
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail(['id']);
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.client_accounts.view');
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.client_projects.view');
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.client_projects.revoke');
            $scope = PortalAccess::query()->where('organization_id', $organization->id)->where('user_id', $client)->whereKey($grant);
            (clone $scope)->firstOrFail(['id']);
            $user = User::query()->whereKey($client)->lockForUpdate()->firstOrFail();
            $record = $scope->lockForUpdate()->firstOrFail();
            $reason = trim($reason);
            if ($reason === '' || mb_strlen($reason) > 500) {
                throw ValidationException::withMessages(['reason' => __('Enter a reason of up to 500 characters.')]);
            }
            $project = $this->projects->find($organization->id, $record->project_id);
            if ($project === null || ! $user->hasVerifiedEmail() || ! $this->eligibility->allows($record, $project)) {
                throw ValidationException::withMessages(['reason' => __('This project access is no longer available.')]);
            }
            $this->revoke->handle($organization, $actor, $record, $reason);
        }, 3);
    }
}
