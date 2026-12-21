<?php

namespace Modules\Publishing\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;

final class SyncSiteLocale
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, Site $site, int $localeId, bool $enabled): SiteLocale
    {
        if ($site->organization_id !== $organization->id) {
            abort(404);
        }

        if (! Locale::query()->where('organization_id', $organization->id)->whereKey($localeId)->exists()) {
            throw ValidationException::withMessages(['locale_id' => 'Locale must belong to this organisation.']);
        }

        $record = SiteLocale::query()->updateOrCreate(
            [
                'organization_id' => $organization->id,
                'site_id' => $site->id,
                'locale_id' => $localeId,
            ],
            [
                'enabled' => $enabled,
            ],
        );

        $this->audit->record($organization, $actor, 'site_locale.updated', 'site_locale', $record->id, [
            'site_id' => $site->id,
            'locale_id' => $localeId,
            'enabled' => $enabled,
        ]);

        return $record;
    }
}
