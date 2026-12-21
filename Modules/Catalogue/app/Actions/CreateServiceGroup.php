<?php

namespace Modules\Catalogue\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Str;
use Modules\Catalogue\Models\ServiceGroup;

final class CreateServiceGroup
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @param array{code: string, name: string, description: string, strategy: string} $data */
    public function handle(Organization $organization, Membership $actor, array $data): ServiceGroup
    {
        $group = ServiceGroup::create([
            'organization_id' => $organization->id,
            'code' => Str::snake(trim($data['code'])),
            'name' => trim($data['name']),
            'description' => trim($data['description']),
            'strategy' => trim($data['strategy']),
        ]);

        $this->audit->record($organization, $actor, 'service_group.created', 'service_group', $group->id, [
            'code' => $group->code,
            'name' => $group->name,
        ]);

        return $group;
    }
}
