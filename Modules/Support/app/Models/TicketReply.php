<?php

namespace Modules\Support\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $ticket_id
 * @property string $author
 * @property bool $from_client
 * @property bool $internal
 * @property int|null $member_id
 * @property list<array{asset:int,title:string,url:string}>|null $attachments
 * @property string $body
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'ticket_id', 'author', 'from_client', 'body', 'internal', 'attachments', 'member_id'])]
class TicketReply extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['from_client' => 'boolean', 'internal' => 'boolean', 'attachments' => 'array'];
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
