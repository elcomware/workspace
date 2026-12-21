<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Str;
use Modules\Access\Models\Role;
use Modules\Access\Services\AuditLogger;

final class CreateRole
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{code: string, title: string} $data */
    public function handle(Organization $organization, Membership $actor, array $data): Role
    {
        $role = Role::create([
            'organization_id' => $organization->id,
            'code' => Str::snake(trim($data['code'])),
            'title' => trim($data['title']),
        ]);

        $this->audit->record($organization, $actor, 'role.created', 'role', $role->id, [
            'code' => $role->code,
            'title' => $role->title,
        ]);

        return $role;
    }
}
