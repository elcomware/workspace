<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\LegalEntity;
use Modules\Access\Services\AuditLogger;

final class MakePrimaryLegalEntity
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Organization $organization, Membership $actor, LegalEntity $entity): LegalEntity
    {
        if ($entity->organization_id !== $organization->id) {
            abort(404);
        }

        if ($entity->status === 'archived') {
            throw ValidationException::withMessages([
                'entity' => 'An archived legal entity cannot be primary.',
            ]);
        }

        if (! $entity->is_primary) {
            DB::transaction(function () use ($organization, $entity): void {
                LegalEntity::query()
                    ->where('organization_id', $organization->id)
                    ->where('is_primary', true)
                    ->whereKeyNot($entity->id)
                    ->update(['is_primary' => false, 'updated_at' => now()]);

                $entity->is_primary = true;
                $entity->save();
            });

            $this->audit->record($organization, $actor, 'legal_entity.made_primary', 'legal_entity', $entity->id, [
                'name' => $entity->name,
                'is_primary' => true,
            ]);
        }

        return $entity;
    }
}
