<?php

namespace Modules\People\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $application_id
 * @property int $letter_id
 * @property Carbon $issued_at
 * @property Carbon $expires_on
 * @property Carbon|null $accepted_at
 * @property string $status
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property string|null $base_pay
 * @property Carbon|null $starts_on
 * @property string|null $terms
 */
#[Fillable(['organization_id', 'application_id', 'letter_id', 'issued_at', 'expires_on', 'accepted_at', 'status', 'base_pay', 'starts_on', 'terms'])]
class JobOffer extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'expires_on' => 'date', 'accepted_at' => 'datetime', 'starts_on' => 'date'];
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return HasOne<Employee, $this> */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class, 'hire_offer_id');
    }
}
