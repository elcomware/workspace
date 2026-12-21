<?php

namespace Modules\Finance\Models\Concerns;

use App\Contracts\Access\LegalEntities;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A book record belongs to one legal entity. When code creates one without naming the entity,
 * it goes to the organisation's primary entity, so older callers keep working.
 *
 * @mixin Model
 */
trait BelongsToLegalEntity
{
    public static function bootBelongsToLegalEntity(): void
    {
        static::creating(function (Model $model): void {
            if ($model->getAttribute('legal_entity_id') === null) {
                $primary = app(LegalEntities::class)->primary((int) $model->getAttribute('organization_id'));
                $model->setAttribute('legal_entity_id', $primary?->id);
            }
        });
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeOfEntity(Builder $query, int $organizationId, int $entityId): Builder
    {
        return $query->where($this->getTable().'.organization_id', $organizationId)->where($this->getTable().'.legal_entity_id', $entityId);
    }
}
