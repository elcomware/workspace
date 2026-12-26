<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Team;
use Modules\Access\Models\Unit;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\AuditLogger;
use Modules\Access\Services\ResourcePermissionCatalog;

final readonly class GrantIndividualPermission
{
    public function __construct(private AccessContext $access, private ResourcePermissionCatalog $catalog, private AuditLogger $audit) {}

    /** @param array{member_id:int,permission_id:int,unit_id?:int|null,team_id?:int|null,starts_at?:string|null,ends_at?:string|null,reason:string} $data */
    public function handle(Organization $organization, Membership $actor, array $data): int
    {
        return DB::transaction(function () use ($organization, $actor, $data): int {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.individual_grants.create');
            $target = Membership::query()->where('organization_id', $organization->id)->whereKey($data['member_id'])->lockForUpdate()->first();
            $permission = Permission::query()->where('organization_id', $organization->id)->whereKey($data['permission_id'])->first();
            if ($target === null || $target->status !== 'active' || $target->id === $actor->id || ! User::query()->whereKey($target->user_id)->whereNotNull('email_verified_at')->exists()) {
                throw ValidationException::withMessages(['member_id' => __('Choose another active verified member of this organisation.')]);
            }
            if ($permission === null || $this->catalog->eligibleGrants($permission->code) === []) {
                throw ValidationException::withMessages(['permission_id' => __('Choose a specific registered permission.')]);
            }
            // Holding the administration permission alone must never confer
            // authority to delegate an operation the administrator lacks.
            $this->access->lockGlobalPermission($organization, $actor, $permission->code);
            $unit = $data['unit_id'] ?? null;
            $team = $data['team_id'] ?? null;
            if (($unit !== null && $team !== null)
                || ($unit !== null && ! Unit::query()->where('organization_id', $organization->id)->whereKey($unit)->exists())
                || ($team !== null && ! Team::query()->where('organization_id', $organization->id)->whereKey($team)->exists())) {
                throw ValidationException::withMessages(['scope' => __('Choose one scope within this organisation.')]);
            }
            if ($team !== null && ! DB::table('team_members')->where('organization_id', $organization->id)->where('team_id', $team)->where('member_id', $target->id)
                ->where('starts', '<', now()->addDay()->toDateString())->where(fn ($query) => $query->whereNull('ends')->orWhere('ends', '>=', now()->toDateString()))->exists()) {
                throw ValidationException::withMessages(['scope' => __('The member must currently belong to this team.')]);
            }
            $reason = trim($data['reason']);
            try {
                $start = isset($data['starts_at']) ? Carbon::parse($data['starts_at']) : now();
                $end = isset($data['ends_at']) ? Carbon::parse($data['ends_at']) : null;
            } catch (\Exception) {
                throw ValidationException::withMessages(['starts_at' => __('Choose valid access dates.')]);
            }
            if ($end !== null && $end <= $start) {
                throw ValidationException::withMessages(['ends_at' => __('Access must end after it starts.')]);
            }
            if ($reason === '' || mb_strlen($reason) > 500) {
                throw ValidationException::withMessages(['reason' => __('Enter a reason of up to 500 characters.')]);
            }
            $overlap = DB::table('member_permission_grants')->where('organization_id', $organization->id)->where('member_id', $target->id)
                ->where('permission_id', $permission->id)->where('unit_id', $unit)->where('team_id', $team)->whereNull('revoked_at')
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $start))
                ->when($end !== null, fn ($query) => $query->where('starts_at', '<', $end))->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['permission_id' => __('An overlapping permission grant already exists.')]);
            }
            $id = DB::table('member_permission_grants')->insertGetId(['organization_id' => $organization->id, 'member_id' => $target->id, 'permission_id' => $permission->id, 'unit_id' => $unit, 'team_id' => $team, 'granted_by' => $actor->id, 'starts_at' => $start, 'ends_at' => $end, 'reason' => $reason]);
            $this->audit->record($organization, $actor, 'access.individual_grant.created', 'member_permission_grant', $id, ['member_id' => $target->id, 'permission_id' => $permission->id, 'unit_id' => $unit, 'team_id' => $team]);

            return $id;
        }, 3);
    }
}
