<?php

namespace Modules\Communications\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A shared-inbox thread with one external contact.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $title
 * @property string $contact_name
 * @property string $channel
 * @property string $contact
 * @property string|null $topic
 * @property string|null $stage
 * @property string|null $summary
 * @property string|null $next_action
 * @property int|null $owner_id
 * @property Carbon|null $last_message_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'title', 'contact_name', 'channel', 'contact', 'topic', 'stage', 'summary', 'next_action', 'owner_id', 'last_message_at'])]
class Conversation extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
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

    /** @return HasMany<ConversationMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(ConversationMessage::class);
    }
}
