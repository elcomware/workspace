<?php

namespace Modules\Documents\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string|null $internal_reference
 * @property int $id
 * @property int $organization_id
 * @property int|null $template_id
 * @property int|null $project_id Delivery project (see ProjectPortfolio contract)
 * @property int|null $account_id Sales client account (see ClientAccounts contract)
 * @property int $owner_id
 * @property string $kind
 * @property string $title
 * @property string $status
 * @property string|null $studio_create_attempt
 * @property string|null $studio_create_fingerprint
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'template_id', 'project_id', 'account_id', 'owner_id', 'kind', 'title', 'status'])]
class Document extends Model
{
    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Template, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'owner_id');
    }

    /** @return HasMany<DocumentVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('revision');
    }
}
