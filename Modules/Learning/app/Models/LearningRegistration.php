<?php

namespace Modules\Learning\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $offering_id
 * @property int $user_id
 * @property string $state
 */
final class LearningRegistration extends Model
{
    protected $fillable = ['organization_id', 'offering_id', 'user_id', 'state', 'decided_by', 'decided_at', 'reason'];
}
