<?php

namespace Modules\Publishing\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Media\MediaSpaces;
use App\Contracts\Media\MediaSpaceSummary;
use App\Models\Membership;
use App\Models\Organization;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;

/** First-run setup only; never overwrites an existing site or imports content. */
final class PrepareElcomwareWebsite
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly MediaSpaces $media,
        private readonly CreateLocale $locales,
        private readonly CreateSite $sites,
        private readonly SyncSiteLocale $siteLocales,
    ) {}

    /** @return array{status: 'ready'|'created'|'unchanged', site: int|null} */
    public function handle(Organization $organization, Membership $actor, bool $apply): array
    {
        if ($organization->slug !== 'elcomware-studio'
            || $actor->organization_id !== $organization->id
            || ! $actor->user->hasVerifiedEmail()
            || ! $this->access->hasPermission($actor->user, $organization, 'publishing.manage')) {
            throw new DomainException('An explicit verified Elcomware editor is required.');
        }

        return DB::transaction(function () use ($organization, $actor, $apply): array {
            if ($apply) {
                $actor = $this->access->lockGlobalPermission($organization, $actor, 'publishing.manage');
                $organization = Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            }
            $sites = Site::query()->where('organization_id', $organization->id)->orderBy('id')->get();
            $locales = Locale::query()->where('organization_id', $organization->id)->get();
            $spaces = $this->media->listForOrganization($organization->id);
            if ($sites->isNotEmpty() || $locales->isNotEmpty()) {
                $site = $sites->first();
                if ($site && $site->hostname === 'elcomware.com'
                    && $site->defaultLocale->tag === 'en'
                    && SiteLocale::query()->where('organization_id', $organization->id)->where('site_id', $site->id)
                        ->where('enabled', true)->with('locale')->get()->pluck('locale.tag')->sort()->values()->all() === ['en', 'fr']
                    && $this->hasReviewSpaces($spaces)) {
                    return ['status' => 'unchanged', 'site' => $site->id];
                }
                throw new DomainException('Existing website or locale setup needs review; nothing was changed.');
            }
            if (($spaces !== [] && ! $this->hasReviewSpaces($spaces)) || $organization->currency !== 'XOF') {
                throw new DomainException('Review the existing media libraries and organisation currency before setup.');
            }
            if (! $apply) {
                return ['status' => 'ready', 'site' => null];
            }
            if ($spaces === [] && ! $this->hasReviewSpaces($this->media->syncOrganizationSpaces($organization->id, $actor->id))) {
                throw new DomainException('The required brand and website libraries could not be prepared.');
            }
            $defaults = [
                'direction' => 'ltr', 'currency' => $organization->currency, 'timezone' => 'Africa/Lome',
                'precision_digits' => 0, 'date_pattern' => 'd MMM yyyy', 'percent_pattern' => '#%',
            ];
            $en = $this->locales->handle($organization, $actor, ['tag' => 'en', 'decimal_mark' => '.', 'group_mark' => ','] + $defaults);
            $fr = $this->locales->handle($organization, $actor, ['tag' => 'fr', 'decimal_mark' => ',', 'group_mark' => ' '] + $defaults);
            $site = $this->sites->handle($organization, $actor, ['hostname' => 'elcomware.com', 'name' => 'Elcomware', 'default_locale_id' => $en->id]);
            $this->siteLocales->handle($organization, $actor, $site, $fr->id, true);

            return ['status' => 'created', 'site' => $site->id];
        });
    }

    /** @param list<MediaSpaceSummary> $spaces */
    private function hasReviewSpaces(array $spaces): bool
    {
        $keys = array_map(fn (MediaSpaceSummary $space): string => $space->key, array_filter($spaces, fn (MediaSpaceSummary $space): bool => $space->classification === 'publishable' && $space->visibility === 'public-capable' && ! $space->restrictedRoot && $space->scopeType === null));

        return in_array('brand', $keys, true) && in_array('website', $keys, true);
    }
}
