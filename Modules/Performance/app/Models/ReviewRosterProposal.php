<?php

namespace Modules\Performance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** A confirmed proposal is append-only; launching a review is a separate action. */
#[Fillable(['organization_id', 'scope', 'subject_id', 'as_of', 'include_descendants', 'preview_hash', 'confirmation_hash', 'confirmed_by'])]
final class ReviewRosterProposal extends Model
{
    protected function casts(): array
    {
        return ['as_of' => 'date', 'include_descendants' => 'boolean'];
    }
}
