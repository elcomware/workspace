<?php

namespace Modules\Publishing\Queries;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Services\CmsEntries;
use Modules\Publishing\Services\MenuTree;

/** Inertia props for the Menu builder screen (prototype office/Menus.tsx). */
final class MenusScreenData
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly MenuTree $tree,
    ) {}

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership): array
    {
        $site = Site::query()->where('organization_id', $organization->id)->orderBy('id')->first();
        if ($site === null) {
            return [
                'siteId' => null,
                'languages' => [],
                'draft' => null,
                'published' => null,
                'pages' => [],
                'publicBase' => '/site/'.$organization->slug,
                'canPublish' => false,
            ];
        }

        $published = $this->tree->published($site, $organization->slug);
        $rawDraft = $site->getAttribute('menu_draft');
        $decodedDraft = is_string($rawDraft) ? json_decode($rawDraft, true) : (is_array($rawDraft) ? $rawDraft : null);
        $draft = is_array($decodedDraft) && isset($decodedDraft['header'], $decodedDraft['footer'], $decodedDraft['cta'])
            ? $decodedDraft
            : $published;
        foreach (MenuTree::SHORTCUTS as $placement) {
            if (! array_key_exists($placement, $draft) && array_key_exists($placement, $published)) {
                $draft[$placement] = $published[$placement];
            }
        }

        $languages = $this->tree->languages($site)->map(static function (Locale $locale): array {
            $rawLabel = $locale->getAttribute('label');
            $label = is_string($rawLabel) && $rawLabel !== '' ? $rawLabel : $locale->tag;

            return [
                'id' => $locale->id,
                'tag' => $locale->tag,
                'label' => $label,
            ];
        })->values()->all();

        $pages = [];
        $allPages = Page::query()
            ->where('organization_id', $organization->id)
            ->where('site_id', $site->id)
            ->with(['routes.locale:id,tag', 'routes.versions'])
            ->orderBy('id')
            ->get();

        foreach ($allPages as $page) {
            $routes = CmsEntries::routesByLang($page);
            $enRoute = $routes['en'] ?? null;
            $frRoute = $routes['fr'] ?? null;
            $enLive = $enRoute?->versions->firstWhere('status', 'published');
            $frLive = $frRoute?->versions->firstWhere('status', 'published');
            if ($enLive === null && $frLive === null) {
                continue;
            }
            $enTitle = $enLive !== null && $enLive->title !== CmsEntries::UNTITLED ? $enLive->title : $page->internal_name;
            $frTitle = $frLive !== null && $frLive->title !== CmsEntries::UNTITLED ? $frLive->title : $enTitle;
            $pages[] = [
                'href' => 'page:'.$page->id,
                'en' => $enTitle,
                'fr' => $frTitle,
                'path' => $enRoute !== null ? $enRoute->path : ($frRoute !== null ? $frRoute->path : '/'),
            ];
        }

        $permissions = $this->access->effectivePermissionCodes($membership);
        $canPublish = in_array('publishing.publish', $permissions, true) || in_array('access.manage', $permissions, true);

        return [
            'siteId' => $site->id,
            'languages' => $languages,
            'draft' => $draft,
            'published' => $published,
            'pages' => $pages,
            'publicBase' => '/site/'.$organization->slug,
            'canPublish' => $canPublish,
        ];
    }
}
