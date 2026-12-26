<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Role;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\AuditLogger;

final class CreateRole
{
    public function __construct(private readonly AuditLogger $audit, private readonly AccessContext $access) {}

    /** @param array{code: string, title: string} $data */
    public function handle(Organization $organization, Membership $actor, array $data): Role
    {
        try {
            return DB::transaction(function () use ($organization, $actor, $data): Role {
                $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.roles.create');
                $validated = Validator::make(['code' => trim($data['code']), 'title' => trim($data['title'])], [
                    'code' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/'],
                    'title' => ['required', 'string', 'max:120'],
                ])->validate();
                $role = Role::create(['organization_id' => $organization->id] + $validated);

                // Creating a definition never grants permissions or creates an assignment.
                $this->audit->record($organization, $actor, 'role.created', 'role', $role->id, [
                    'code' => $role->code,
                    'title' => $role->title,
                ]);

                return $role;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            if (! Role::query()->where('organization_id', $organization->id)->where('code', trim($data['code']))->exists()) {
                throw $exception;
            }
            throw ValidationException::withMessages(['code' => __('This role code is already in use.')]);
        }
    }
}
