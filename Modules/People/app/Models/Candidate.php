<?php

namespace Modules\People\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $full_name
 * @property string $email
 * @property string|null $phone
 * @property Carbon|null $consent_at
 * @property Carbon $retain_until
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'full_name', 'email', 'phone', 'consent_at', 'retain_until'])]
class Candidate extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['consent_at' => 'datetime', 'retain_until' => 'date'];
    }
}
