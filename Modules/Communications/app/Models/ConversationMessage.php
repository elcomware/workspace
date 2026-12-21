<?php

namespace Modules\Communications\Models;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $conversation_id
 * @property string $direction client|team
 * @property string $body
 * @property int|null $author_id
 * @property Carbon $sent_at
 * @property Carbon|null $read_at
 */
#[Fillable(['organization_id', 'conversation_id', 'direction', 'body', 'author_id', 'sent_at', 'read_at'])]
class ConversationMessage extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'read_at' => 'datetime'];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'author_id');
    }
}
