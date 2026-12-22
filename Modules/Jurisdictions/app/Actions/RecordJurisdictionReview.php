<?php

namespace Modules\Jurisdictions\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Jurisdictions\Models\JurisdictionPack;
use Modules\Jurisdictions\Models\JurisdictionReview;
use Modules\Jurisdictions\Services\JurisdictionReferenceVersion;

final class RecordJurisdictionReview
{
    public function __construct(
        private readonly LegalEntities $entities,
        private readonly JurisdictionReferenceVersion $versions,
        private readonly AuditTrail $audit,
        private readonly AccessControl $access,
    ) {}

    /** @param array{legal_entity_id:int, source_reference:string, effective_from:string, effective_to:?string} $data */
    public function handle(Organization $organization, Membership $actor, string $code, array $data): JurisdictionReview
    {
        abort_unless($actor->organization_id === $organization->id && $actor->status === 'active', 403);

        return DB::transaction(function () use ($organization, $actor, $code, $data): JurisdictionReview {
            $entity = $this->entities->lock($organization->id, $data['legal_entity_id']);
            abort_if($entity === null, 404);

            // A review can have waited for an entity edit. Authorize the actual
            // account and the fresh membership, not the earlier controller snapshot.
            $currentActor = Membership::query()->where('organization_id', $organization->id)
                ->whereKey($actor->id)->where('user_id', $actor->user_id)
                ->where('status', 'active')->lockForUpdate()->first();
            $user = $currentActor === null ? null : User::query()->find($currentActor->user_id);
            abort_unless($currentActor !== null && $user !== null
                && $this->access->hasPermission($user, $organization, 'access.manage'), 403);

            $pack = JurisdictionPack::query()->where('code', $code)->where('kind', 'country')->firstOrFail();
            if ($entity->packCode !== $pack->code || $entity->country !== $pack->country) {
                throw ValidationException::withMessages(['legal_entity_id' => __('The country rules must match the selected legal entity.')]);
            }

            $review = JurisdictionReview::query()->create([
                'organization_id' => $organization->id,
                'legal_entity_id' => $entity->id,
                'recorded_by' => $currentActor->id,
                'pack_code' => $pack->code,
                'reference_version' => $this->versions->forPack($pack->code),
                'reference_source' => $pack->source,
                'source_reference' => $data['source_reference'],
                'effective_from' => $data['effective_from'],
                'effective_to' => $data['effective_to'],
                'recorded_at' => now(),
            ]);

            // Audit the act and scope only, never the submitted document reference or notes.
            $this->audit->record($organization, $currentActor, 'jurisdiction_review.recorded', 'jurisdiction_review', $review->id, [
                'pack_code' => $pack->code,
                'legal_entity_id' => $entity->id,
            ]);

            return $review;
        });
    }
}
