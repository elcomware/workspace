<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\LegalEntity;
use Modules\Access\Services\AuditLogger;

final class ArchiveLegalEntity
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Organization $organization, Membership $actor, LegalEntity $entity): LegalEntity
    {
        if ($entity->organization_id !== $organization->id) {
            abort(404);
        }

        if ($entity->is_primary) {
            throw ValidationException::withMessages([
                'entity' => __('The primary legal entity cannot be archived. Make another entity primary first.'),
            ]);
        }

        if ($entity->status !== 'archived') {
            $entity->status = 'archived';
            $entity->save();

            $this->audit->record($organization, $actor, 'legal_entity.archived', 'legal_entity', $entity->id, [
                'name' => $entity->name,
                'status' => 'archived',
            ]);
        }

        return $entity;
    }
}
