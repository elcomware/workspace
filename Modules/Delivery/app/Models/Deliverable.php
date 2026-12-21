<?php

namespace Modules\Delivery\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $project_id
 * @property int|null $output_id
 * @property string $title
 * @property Carbon $due_on
 * @property string $status
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'project_id', 'output_id', 'title', 'due_on', 'status'])]
class Deliverable extends Model
{
    /** @return HasMany<DeliverableVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(DeliverableVersion::class)->orderByDesc('revision');
    }
}
