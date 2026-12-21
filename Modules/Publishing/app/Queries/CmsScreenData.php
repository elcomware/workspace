<?php

namespace Modules\Publishing\Queries;

use App\Models\Membership;
use App\Models\Organization;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Services\CmsEntries;

/** Inertia props for the website CMS screen (prototype office/CMS.tsx, view "cms"). */
final class CmsScreenData
{
    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership): array
    {
        $site = Site::query()->where('organization_id', $organization->id)->orderBy('id')->first();
        if ($site === null) {
            return ['entries' => [], 'urls' => (object) [], 'home' => ['en' => null, 'fr' => null]];
        }

        $pages = Page::query()
            ->where('organization_id', $organization->id)
            ->where('site_id', $site->id)
            ->with(['routes.locale:id,tag', 'routes.versions'])
            ->orderBy('id')
            ->get();

        $entries = [];
        $urls = [];
        $home = ['en' => null, 'fr' => null];
        foreach ($pages as $page) {
            $entry = CmsEntries::entry($page);
            if ($entry === null) {
                continue;
            }
            $links = [];
            foreach (CmsEntries::routesByLang($page) as $lang => $route) {
                $links[$lang] = $this->publicUrl($organization, $route);
            }
            if ($entry['kind'] === 'home') {
                $home = [...$home, ...$links];
            }
            $entries[] = $entry;
            $urls[$entry['id']] = $links;
        }

        usort($entries, fn (array $a, array $b): int => [array_search($a['kind'], CmsEntries::KINDS, true), (int) $a['id']]
            <=> [array_search($b['kind'], CmsEntries::KINDS, true), (int) $b['id']]);

        return [
            'entries' => $entries,
            'urls' => (object) $urls,
            'home' => $home,
        ];
    }

    private function publicUrl(Organization $organization, PageRoute $route): string
    {
        return '/site/'.$organization->slug.'/'.$route->locale->tag.'/'.ltrim($route->path, '/');
    }
}
