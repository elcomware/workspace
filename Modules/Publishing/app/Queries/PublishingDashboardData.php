<?php

namespace Modules\Publishing\Queries;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Publishing\Models\ContentBlock;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Menu;
use Modules\Publishing\Models\MenuItem;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\Question;
use Modules\Publishing\Models\Questionnaire;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;

final class PublishingDashboardData
{
    public function __construct(private readonly AccessControl $access) {}

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership): array
    {
        $codes = $this->access->effectivePermissionCodes($membership);
        $can = fn (string $perm): bool => in_array($perm, $codes, true) || in_array('access.manage', $codes, true);

        $locales = Locale::query()
            ->where('organization_id', $organization->id)
            ->orderBy('tag')
            ->get(['id', 'tag', 'direction', 'currency', 'timezone', 'decimal_mark', 'group_mark', 'precision_digits', 'date_pattern', 'percent_pattern', 'fallback_id'])
            ->all();

        $sites = Site::query()
            ->where('organization_id', $organization->id)
            ->with('siteLocales:id,site_id,locale_id,enabled')
            ->orderBy('name')
            ->get(['id', 'hostname', 'default_locale_id', 'name', 'contacts', 'social_links'])
            ->map(fn (Site $site): array => [
                'id' => $site->id,
                'hostname' => $site->hostname,
                'default_locale_id' => $site->default_locale_id,
                'name' => $site->name,
                'contacts' => $site->contacts,
                'social_links' => $site->social_links,
                'locales' => $site->siteLocales->map(fn (SiteLocale $sl): array => [
                    'locale_id' => $sl->locale_id,
                    'enabled' => $sl->enabled,
                ])->all(),
            ])
            ->all();

        $pages = Page::query()
            ->where('organization_id', $organization->id)
            ->with([
                'routes.versions.blocks',
                'routes.versions.questionnaires.questions',
                'routes.locale:id,tag,direction',
            ])
            ->orderByDesc('id')
            ->get(['id', 'site_id', 'parent_id', 'kind', 'internal_name', 'template'])
            ->map(fn (Page $page): array => [
                'id' => $page->id,
                'site_id' => $page->site_id,
                'parent_id' => $page->parent_id,
                'kind' => $page->kind,
                'internal_name' => $page->internal_name,
                'template' => $page->template,
                'routes' => $page->routes->map(fn (PageRoute $route): array => [
                    'id' => $route->id,
                    'site_id' => $route->site_id,
                    'locale_id' => $route->locale_id,
                    'locale_tag' => $route->locale->tag,
                    'path' => $route->path,
                    'versions' => $route->versions->map(fn (PageVersion $v): array => [
                        'id' => $v->id,
                        'revision' => $v->revision,
                        'title' => $v->title,
                        'description' => $v->description,
                        'status' => $v->status,
                        'published_at' => $v->published_at?->toISOString(),
                        'blocks' => $v->blocks->map(fn (ContentBlock $b): array => [
                            'id' => $b->id,
                            'kind' => $b->kind,
                            'settings' => $b->settings,
                            'body' => $b->body,
                        ])->all(),
                        'questionnaires' => $v->questionnaires->map(fn (Questionnaire $q): array => [
                            'id' => $q->id,
                            'title' => $q->title,
                            'questions' => $q->questions->map(fn (Question $item): array => [
                                'id' => $item->id,
                                'prompt' => $item->prompt,
                                'kind' => $item->kind,
                                'required' => $item->required,
                            ])->all(),
                        ])->all(),
                    ])->all(),
                ])->all(),
            ])
            ->all();

        $menus = Menu::query()
            ->where('organization_id', $organization->id)
            ->with(['locale:id,tag', 'items.route:id,path'])
            ->orderBy('placement')
            ->get(['id', 'site_id', 'locale_id', 'placement'])
            ->map(fn (Menu $menu): array => [
                'id' => $menu->id,
                'site_id' => $menu->site_id,
                'locale_id' => $menu->locale_id,
                'locale_tag' => $menu->locale->tag,
                'placement' => $menu->placement,
                'items' => $menu->items->map(fn (MenuItem $item): array => [
                    'id' => $item->id,
                    'parent_id' => $item->parent_id,
                    'label' => $item->label,
                    'position' => $item->position,
                    'icon' => $item->icon,
                    'route_id' => $item->route_id,
                    'route_path' => $item->route?->path,
                    'external_url' => $item->external_url,
                ])->all(),
            ])
            ->all();

        return [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'currency' => $organization->currency,
            ],
            'locales' => $locales,
            'sites' => $sites,
            'pages' => $pages,
            'menus' => $menus,
            'capabilities' => [
                'manage' => $can('publishing.manage'),
                'publish' => $can('publishing.publish'),
            ],
        ];
    }
}
