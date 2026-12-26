<?php

namespace Modules\Access\Services;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Modules\Access\Models\Role;

final readonly class RolePermissionAuthority
{
    public function __construct(private ResourcePermissionCatalog $catalog, private AccessContext $access) {}

    /** @param list<string> $codes */
    public function revision(array $codes): string
    {
        sort($codes, SORT_STRING);

        return hash('sha256', implode("\n", $codes));
    }

    /** @param list<string> $direct */
    public function editable(Role $role, Membership $actor, array $direct): bool
    {
        return $role->organization_id === $actor->organization_id && $role->code !== 'executive_director'
            && ! in_array('access.manage', $direct, true)
            && ! DB::table('role_assignments')->where('organization_id', $role->organization_id)->where('role_id', $role->id)->where('member_id', $actor->id)
                ->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>', now()))->exists();
    }

    /** @return list<string> */
    private function operations(string $code): array
    {
        return array_values(array_filter($this->catalog->concreteRequirements(), fn (string $operation): bool => in_array($code, $this->catalog->eligibleGrants($operation), true)));
    }

    /** @param array<int,string> $actorCodes */
    public function canDelegate(array $actorCodes, string $code): bool
    {
        $operations = $this->operations($code);
        if ($operations === [] || (str_ends_with($code, '.*') && ! in_array($code, $actorCodes, true) && ! in_array('access.manage', $actorCodes, true))) {
            return false;
        }
        foreach ($operations as $operation) {
            if (! $this->access->allowsPermissionCodes($actorCodes, $operation)) {
                return false;
            }
        }

        return true;
    }

    /** @param array<int,string> $actorCodes */
    public function canDelegateLegacy(array $actorCodes, string $code): bool
    {
        return $code !== 'access.manage'
            && ($code !== 'roles.manage' || in_array('access.manage', $actorCodes, true))
            && $this->access->allowsPermissionCodes($actorCodes, $code);
    }

    /**
     * @param  list<string>  $roleCodes
     * @param  array<int,string>  $actorCodes
     */
    public function canAssign(string $roleCode, array $roleCodes, array $actorCodes): bool
    {
        if ($roleCode === 'executive_director' || in_array('access.manage', $roleCodes, true)) {
            return false;
        }
        foreach ($roleCodes as $code) {
            if ($this->catalog->registeredGrant($code) ? ! $this->canDelegate($actorCodes, $code) : ! $this->canDelegateLegacy($actorCodes, $code)) {
                return false;
            }
        }

        return true;
    }

    /** @return list<array{value:int,label:string}> */
    public function assignableChoices(int $org, Membership $actor, string $search): array
    {
        $roles = Role::query()->where('organization_id', $org)->where('code', '!=', 'executive_director')->when($search !== '', fn ($q) => $q->where(fn ($filter) => $filter->whereLike('title', '%'.$search.'%')->orWhereLike('code', '%'.$search.'%')))->orderBy('title')->orderBy('id')->limit(100)->get(['id', 'organization_id', 'code', 'title']);
        $permissions = DB::table('role_permissions as rp')->join('permissions as p', fn ($j) => $j->on('p.organization_id', 'rp.organization_id')->on('p.id', 'rp.permission_id'))->where('rp.organization_id', $org)->whereIn('rp.role_id', $roles->pluck('id'))->get(['rp.role_id', 'p.code'])->groupBy('role_id');
        $actorCodes = $this->access->effectivePermissionCodes($actor);

        $choices = [];
        foreach ($roles as $role) {
            $codes = array_values($permissions->get($role->id, collect())->pluck('code')->filter(fn ($code): bool => is_string($code))->map(fn ($code): string => (string) $code)->all());
            if ($this->canAssign($role->code, $codes, $actorCodes)) {
                $choices[] = ['value' => $role->id, 'label' => $role->title];
            }
            if (count($choices) === 25) {
                break;
            }
        }

        return $choices;
    }

    /** @return list<string> */
    public function delegatableCodes(Membership $actor): array
    {
        $codes = $this->access->effectivePermissionCodes($actor);

        return array_values(array_filter(array_keys($this->catalog->definitions()), fn (string $code): bool => $this->canDelegate($codes, $code)));
    }

    /** @param array<int,string> $actorCodes */
    public function lockDelegation(Organization $organization, Membership $actor, string $code, array $actorCodes): void
    {
        if (! $this->canDelegate($actorCodes, $code)) {
            throw new AuthorizationException;
        }
        foreach ($this->operations($code) as $operation) {
            $this->access->lockGlobalPermission($organization, $actor, $operation);
        }
        // A wildcard also includes future registered operations; ordinary
        // delegated editors cannot create one just by holding today's actions.
        if (str_ends_with($code, '.*')) {
            $this->access->lockExactGlobalPermission($organization, $actor, in_array('access.manage', $actorCodes, true) ? 'access.manage' : $code);
        }
    }
}
