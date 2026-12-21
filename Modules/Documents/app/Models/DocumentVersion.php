<?php

namespace Modules\Documents\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $document_id
 * @property int $revision
 * @property int $editor_id
 * @property array<string, mixed> $content
 * @property int|null $output_id
 * @property int|null $approval_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'document_id', 'revision', 'editor_id', 'content', 'output_id', 'approval_id'])]
class DocumentVersion extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'content' => 'array',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'editor_id');
    }
}
