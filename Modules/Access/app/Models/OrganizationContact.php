<?php

namespace Modules\Access\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Public organisation and contact details: a working draft and the published copy.
 *
 * @property int $id
 * @property int $organization_id
 * @property array<string, mixed> $draft
 * @property array<string, mixed> $published
 * @property int|null $updated_by
 * @property Carbon|null $published_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'draft', 'published', 'updated_by', 'published_at'])]
class OrganizationContact extends Model
{
    /** Field order shown in Settings › Organisation. */
    public const array FIELDS = [
        'organisation', 'address', 'phone', 'email', 'linkedin', 'github', 'whatsapp',
        'facebook', 'instagram', 'youtube', 'x',
    ];

    protected function casts(): array
    {
        return [
            'draft' => 'array',
            'published' => 'array',
            'published_at' => 'datetime',
        ];
    }
}
