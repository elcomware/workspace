<?php

namespace Modules\Integrations\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $connection_id
 * @property int $generation
 * @property string $client_binding
 * @property string $subject_fingerprint
 * @property string $state
 * @property string|null $attempt_digest
 * @property CarbonImmutable|null $sending_at
 * @property CarbonImmutable|null $dispatched_at
 * @property CarbonImmutable|null $finished_at
 * @property string|null $provider_calendar_id
 */
#[Fillable(['organization_id', 'connection_id', 'generation', 'client_binding', 'subject_fingerprint', 'state', 'attempt_digest', 'sending_at', 'dispatched_at', 'finished_at', 'provider_calendar_id'])]
final class PersonalCalendarProvision extends Model
{
    protected $hidden = ['client_binding', 'subject_fingerprint', 'attempt_digest', 'provider_calendar_id'];

    public function isUnusedReady(): bool
    {
        return $this->state === 'ready' && $this->attempt_digest === null
            && $this->sending_at === null && $this->dispatched_at === null
            && $this->finished_at === null && $this->provider_calendar_id === null;
    }

    protected function casts(): array
    {
        return [
            'generation' => 'integer',
            'sending_at' => 'immutable_datetime',
            'dispatched_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }
}
