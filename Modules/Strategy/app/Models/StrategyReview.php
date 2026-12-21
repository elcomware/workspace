<?php

namespace Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $plan_id
 * @property string $title
 * @property string $quarter
 * @property Carbon $scheduled_on
 * @property string $status
 * @property int|null $chair_id
 * @property list<array<string, mixed>>|null $agenda
 * @property list<array<string, mixed>>|null $decisions
 * @property list<array<string, mixed>>|null $actions
 * @property int|null $exported_document_id
 * @property string|null $summary
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'organization_id', 'plan_id', 'title', 'quarter', 'scheduled_on', 'status',
    'chair_id', 'agenda', 'decisions', 'actions', 'exported_document_id', 'summary',
])]
class StrategyReview extends Model
{
    protected $table = 'strategy_reviews';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'scheduled_on' => 'date',
            'agenda' => 'array',
            'decisions' => 'array',
            'actions' => 'array',
        ];
    }
}
