<?php

namespace Modules\Performance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The current editable draft; published versions are separate snapshots.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $draft_revision
 * @property array<string, mixed>|null $draft_definition
 */
#[Fillable(['organization_id', 'draft_revision', 'draft_definition', 'created_by'])]
final class ReviewTemplate extends Model
{
    protected function casts(): array
    {
        return ['draft_definition' => 'array', 'draft_revision' => 'integer'];
    }
}
