<?php

namespace Modules\Publishing\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $hostname
 * @property int $default_locale_id
 * @property string $name
 * @property array<string, mixed> $contacts
 * @property array<string, mixed> $social_links
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'hostname', 'default_locale_id', 'name', 'contacts', 'social_links'])]
class Site extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'contacts' => 'array',
            'social_links' => 'array',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Locale, $this> */
    public function defaultLocale(): BelongsTo
    {
        return $this->belongsTo(Locale::class, 'default_locale_id');
    }

    /** @return HasMany<SiteLocale, $this> */
    public function siteLocales(): HasMany
    {
        return $this->hasMany(SiteLocale::class);
    }

    /** @return HasMany<Page, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }
}
