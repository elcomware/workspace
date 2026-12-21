<?php

namespace Modules\Communications\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $version_id Studio document revision (App\Contracts\Documents\DocumentRevisions)
 * @property string $recipient
 * @property int $sender_id
 * @property Carbon $send_after
 * @property Carbon|null $sent_at
 * @property string $status
 * @property string|null $provider_ref
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'version_id', 'recipient', 'sender_id', 'send_after', 'sent_at', 'status', 'provider_ref'])]
class MailQueueItem extends Model
{
    protected $table = 'mail_queue';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'send_after' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'sender_id');
    }
}
