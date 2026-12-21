<?php

namespace Modules\Catalogue\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A publication of an offer's web copy that a later publish or unpublish replaced.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $offer_id
 * @property array<string, mixed> $content
 * @property int|null $author_id
 * @property Carbon $replaced_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'offer_id', 'content', 'author_id', 'replaced_at'])]
class OfferPublication extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'content' => 'array',
            'replaced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }
}
