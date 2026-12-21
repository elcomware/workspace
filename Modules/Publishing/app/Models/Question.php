<?php

namespace Modules\Publishing\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $questionnaire_id
 * @property string $prompt
 * @property string $kind
 * @property array<int, string>|null $choices
 * @property int $position
 * @property bool $required
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'questionnaire_id', 'prompt', 'kind', 'choices', 'position', 'required'])]
class Question extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'choices' => 'array',
            'required' => 'boolean',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Questionnaire, $this> */
    public function questionnaire(): BelongsTo
    {
        return $this->belongsTo(Questionnaire::class);
    }
}
