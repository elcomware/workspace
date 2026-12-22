<?php

namespace Modules\Marketing\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property string $channel
 * @property int $owner_id
 * @property string $budget
 * @property string $currency
 * @property Carbon $starts
 * @property Carbon|null $ends
 * @property string $status
 * @property string|null $public_enquiry_code
 * @property int|null $article_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id',
    'name',
    'channel',
    'owner_id',
    'budget',
    'currency',
    'starts',
    'ends',
    'status',
    'article_id',
])]
class Campaign extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'budget' => 'decimal:4',
            'starts' => 'date',
            'ends' => 'date',
        ];
    }

    public function acceptsPublicEnquiries(string $today): bool
    {
        return $this->status === 'ready'
            && $this->starts->toDateString() <= $today
            && ($this->ends === null || $this->ends->toDateString() >= $today);
    }

    /** Detect changes even when two edits happen within the same second. */
    public function planVersion(): string
    {
        return hash('sha256', json_encode([$this->name, $this->channel, $this->article_id, $this->starts->toDateString(), $this->status], JSON_THROW_ON_ERROR));
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'owner_id');
    }
}
