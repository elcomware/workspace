<?php

namespace Modules\Integrations\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $connection_id
 * @property int $actor_id
 * @property int $generation
 * @property string $attempt
 * @property string $state
 */
final class SlackWebhookTest extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['generation' => 'integer'];
    }
}
