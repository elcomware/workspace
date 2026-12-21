<?php

namespace Modules\Publishing\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;

final class CreateSite
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param array{
     *   hostname: string,
     *   default_locale_id: int,
     *   name: string,
     *   contacts?: array<string, mixed>,
     *   social_links?: array<string, mixed>
     * } $data
     */
    public function handle(Organization $organization, Membership $actor, array $data): Site
    {
        if (! Locale::query()->where('organization_id', $organization->id)->whereKey($data['default_locale_id'])->exists()) {
            throw ValidationException::withMessages(['default_locale_id' => 'Default locale must belong to this organisation.']);
        }

        return DB::transaction(function () use ($organization, $actor, $data): Site {
            $site = Site::create([
                'organization_id' => $organization->id,
                'hostname' => Str::lower(trim($data['hostname'])),
                'default_locale_id' => $data['default_locale_id'],
                'name' => trim($data['name']),
                'contacts' => $data['contacts'] ?? [],
                'social_links' => $data['social_links'] ?? [],
            ]);

            SiteLocale::create([
                'organization_id' => $organization->id,
                'site_id' => $site->id,
                'locale_id' => $site->default_locale_id,
                'enabled' => true,
            ]);

            $this->audit->record($organization, $actor, 'site.created', 'site', $site->id, [
                'hostname' => $site->hostname,
                'name' => $site->name,
            ]);

            return $site;
        });
    }
}
