<?php

namespace Modules\Integrations\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $organization_id
 * @property string|null $webhook_url
 * @property string $destination
 * @property int $generation
 */
final class SlackWebhookConnection extends Model
{
    protected $guarded = [];

    protected $hidden = ['webhook_url'];

    protected function casts(): array
    {
        return ['webhook_url' => 'encrypted', 'generation' => 'integer'];
    }
}
