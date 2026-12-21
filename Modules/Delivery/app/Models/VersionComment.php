<?php

namespace Modules\Delivery\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A comment on a deliverable version, from the team or the client.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $version_id
 * @property string $author
 * @property bool $from_client
 * @property string $body
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'version_id', 'author', 'from_client', 'body'])]
class VersionComment extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['from_client' => 'boolean'];
    }

    /** @return BelongsTo<DeliverableVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(DeliverableVersion::class, 'version_id');
    }
}
