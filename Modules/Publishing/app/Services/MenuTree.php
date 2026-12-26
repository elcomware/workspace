<?php

namespace Modules\Publishing\Services;

use App\Support\PublicSiteRoutes;
use Illuminate\Support\Collection;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Menu;
use Modules\Publishing\Models\MenuItem;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\Site;

/**
 * The menu builder edits one language-independent document per site (header
 * and footer groups → columns → links, the footer call to action, the studio
 * statement and the public contact details), with the wording of every
 * language side by side. Published, it is stored relationally: one menu per
 * locale and placement ("header", "footer", "cta"), whose items share a stable
 * `key` across languages. This class reads that published state back into the
 * document, and resolves links to page routes.
 *
 * Link targets inside the document: "page:<page id>", a site path such as
 * "/services/" (relative to the language root), a workspace path ("/dashboard",
 * "/work/…") or an https:// address.
 */
final class MenuTree
{
    public const SHORTCUTS = ['utility', 'rail'];

    public const PLACEMENTS = ['header', 'footer', 'cta', ...self::SHORTCUTS];

    public static function flat(string $placement): bool
    {
        return $placement === 'cta' || in_array($placement, self::SHORTCUTS, true);
    }

    public const CONTACT_KEYS = ['organisation', 'address', 'phone', 'email', 'linkedin', 'github', 'whatsapp', 'facebook', 'instagram', 'youtube', 'x'];

    public const CONTACT_FIELDS = ['organisation', 'address', 'phone', 'email'];

    /**
     * Languages of the site, default locale first.
     *
     * @return Collection<int, Locale>
     */
    public function languages(Site $site): Collection
    {
        $ids = $site->siteLocales()->pluck('locale_id')->all();

        return Locale::query()
            ->where('organization_id', $site->organization_id)
            ->whereIn('id', $ids)
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$site->default_locale_id])
            ->orderBy('id')
            ->get();
    }

    public static function publicBase(string $organizationSlug, string $tag): string
    {
        return '/site/'.$organizationSlug.'/'.$tag;
    }

    /**
     * @return array{
     *   contact: array<string, string>,
     *   header: list<array<string, mixed>>,
     *   footer: list<array<string, mixed>>,
     *   tagline: array<string, string>,
     *   cta: array<string, mixed>,
     *   utility?: list<array<string, mixed>>,
     *   rail?: list<array<string, mixed>>
     * }
     */
    public function published(Site $site, string $organizationSlug): array
    {
        $languages = $this->languages($site);
        $tags = $languages->pluck('tag')->all();
        $blank = array_fill_keys($tags, '');

        $menus = Menu::query()
            ->where('organization_id', $site->organization_id)
            ->where('site_id', $site->id)
            ->whereIn('placement', self::PLACEMENTS)
            ->get();

        $items = MenuItem::query()
            ->where('organization_id', $site->organization_id)
            ->whereIn('menu_id', $menus->pluck('id'))
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $routes = PageRoute::query()
            ->where('organization_id', $site->organization_id)
            ->whereIn('id', $items->pluck('route_id')->filter()->unique())
            ->pluck('page_id', 'id');

        $tagOf = $languages->pluck('tag', 'id');
        $master = $languages->first();

        // Wording of every language, by placement and key.
        $text = [];
        foreach ($menus as $menu) {
            $tag = $tagOf[$menu->locale_id] ?? null;
            if ($tag === null) {
                continue;
            }
            foreach ($items->where('menu_id', $menu->id) as $item) {
                $key = $this->keyOf($item);
                $text[$menu->placement][$key]['label'][$tag] = $item->label;
                $text[$menu->placement][$key]['desc'][$tag] = (string) $item->description;
            }
        }

        /**
         * @return list<array<string, mixed>>
         */
        $tree = function (string $placement) use ($menus, $items, $master, $text, $blank, $routes, $organizationSlug): array {
            $menu = $master ? $menus->first(fn (Menu $m): bool => $m->placement === $placement && $m->locale_id === $master->id) : null;
            if (! $menu) {
                return [];
            }
            $own = $items->where('menu_id', $menu->id);
            $node = function (MenuItem $item, int $depth) use (&$node, $own, $text, $blank, $placement, $routes, $master, $organizationSlug): array {
                $key = $this->keyOf($item);
                $entry = [
                    'id' => $key,
                    'label' => array_merge($blank, $text[$placement][$key]['label'] ?? []),
                    'desc' => array_merge($blank, $text[$placement][$key]['desc'] ?? []),
                    'iconMedia' => $item->getAttribute('icon_media'), 'icon' => (string) ($item->icon ?? 'link'),
                    'href' => $this->hrefOf($item, $routes->all(), $organizationSlug, $master->tag ?? ''),
                    'hidden' => (bool) $item->getAttribute('hidden'),
                ];
                if ($depth < 2) {
                    $entry[$depth === 0 ? 'columns' : 'links'] = array_values($own
                        ->where('parent_id', $item->id)
                        ->map(fn (MenuItem $child): array => $node($child, $depth + 1))
                        ->all());
                }

                return $entry;
            };

            return array_values($own->whereNull('parent_id')->map(fn (MenuItem $root): array => $node($root, self::flat($placement) ? 2 : 0))->all());
        };

        $cta = $tree('cta')[0] ?? [
            'id' => 'cta', 'label' => $blank, 'desc' => $blank, 'icon' => 'messages', 'href' => '/contact/', 'hidden' => true,
        ];

        /** @var array<string, string> $tagline */
        $tagline = $blank;
        foreach ($menus->where('placement', 'footer') as $menu) {
            $tag = $tagOf[$menu->locale_id] ?? null;
            if ($tag !== null) {
                $tagline[$tag] = (string) $menu->tagline;
            }
        }

        $result = [
            'contact' => $this->contact($site),
            'header' => $tree('header'),
            'footer' => $tree('footer'),
            'tagline' => $tagline,
            'cta' => $cta,
        ];
        foreach (self::SHORTCUTS as $placement) {
            if ($menus->contains('placement', $placement)) {
                $result[$placement] = $tree($placement);
            }
        }

        return $result;
    }

    /** @return array<string, string> */
    public function contact(Site $site): array
    {
        $values = [...($site->social_links ?? []), ...($site->contacts ?? [])];
        $contact = [];
        foreach (self::CONTACT_KEYS as $key) {
            $value = $values[$key] ?? '';
            $contact[$key] = is_string($value) ? $value : '';
        }

        return $contact;
    }

    public function keyOf(MenuItem $item): string
    {
        return $item->key ?? 'item-'.$item->id;
    }

    /** @param array<int, int> $routePages route id → page id */
    private function hrefOf(MenuItem $item, array $routePages, string $organizationSlug, string $tag): string
    {
        if ($item->route_id !== null && isset($routePages[$item->route_id])) {
            return 'page:'.$routePages[$item->route_id];
        }

        $url = (string) $item->external_url;
        $base = '/site/'.$organizationSlug.'/';
        if (str_starts_with($url, $base)) {
            $rest = substr($url, strlen($base));
            $slash = strpos($rest, '/');

            return $slash === false ? '/' : substr($rest, $slash);
        }

        return $url === '' ? '/' : $url;
    }

    /** Workspace paths are kept as they are; other local paths are relative to the language root. */
    public static function isWorkspacePath(string $href): bool
    {
        $path = parse_url($href, PHP_URL_PATH);
        if (! is_string($path)) {
            return false;
        }
        $path = rtrim($path, '/');
        if (PublicSiteRoutes::knownBriefSource(trim($path, '/')) !== null) {
            return false;
        }

        return in_array($path, ['/dashboard', '/login', '/portal'], true) || str_starts_with($path, '/work/');
    }

    /** Same rule as the prototype's menuHref(): local paths or https without credentials. */
    public static function validHref(string $href): bool
    {
        if (preg_match('/^page:\d+$/', $href) === 1) {
            return true;
        }
        if ($href === '' || preg_match('/[\s\\\\\x00-\x1f\x7f]/', $href) === 1 || strlen($href) > 500) {
            return false;
        }
        if (preg_match('#^https://#i', $href) === 1) {
            $parts = parse_url($href);

            return is_array($parts) && isset($parts['host']) && ! isset($parts['user']) && ! isset($parts['pass']);
        }

        return str_starts_with($href, '/') && ! str_starts_with($href, '//') && ! str_contains($href, '/../') && ! str_ends_with($href, '/..');
    }
}
