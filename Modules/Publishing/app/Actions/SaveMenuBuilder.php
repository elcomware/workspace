<?php

namespace Modules\Publishing\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Media\MediaSelections;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Menu;
use Modules\Publishing\Models\MenuItem;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Services\HierarchyGuard;
use Modules\Publishing\Services\MenuTree;

/**
 * Saves the menu builder document as the site's shared draft, or publishes it:
 * every language gets its own header, footer and call-to-action menu whose
 * items are rewritten in place (matched on their stable key), links to pages
 * resolve to that language's page route, and the contact details move to the
 * site.
 */
final class SaveMenuBuilder
{
    private const MAX_GROUPS = 16;

    private const MAX_COLUMNS = 12;

    private const MAX_LINKS = 50;

    public function __construct(
        private readonly MenuTree $tree,
        private readonly HierarchyGuard $guard,
        private readonly AuditTrail $audit,
    ) {}

    /** @param array<string, mixed> $document */
    public function saveDraft(Organization $organization, Membership $actor, Site $site, array $document): void
    {
        $this->assertSite($organization, $site);
        $tags = array_values($this->tree->languages($site)->pluck('tag')->map(static fn (mixed $t): string => (string) $t)->all());
        $clean = $this->normalise($this->preserveShortcuts($document, $site, $organization->slug), $tags, false);

        DB::transaction(function () use ($actor, $site, $clean) {
            $clean = $this->mediaIcons($actor, $site, $clean, 'menu-draft');
            $site->forceFill(['menu_draft' => json_encode($clean, JSON_THROW_ON_ERROR)])->save();
        });

        $this->audit->record($organization, $actor, 'menus.draft_saved', 'site', $site->id);
    }

    /** @param array<string, mixed> $document */
    public function publish(Organization $organization, Membership $actor, Site $site, array $document): void
    {
        $this->assertSite($organization, $site);
        $languages = $this->tree->languages($site);
        $tags = array_values($languages->pluck('tag')->map(static fn (mixed $t): string => (string) $t)->all());
        $clean = $this->normalise($this->preserveShortcuts($document, $site, $organization->slug), $tags, true);

        DB::transaction(function () use ($organization, $site, $languages, $clean, $actor): void {
            $clean = $this->mediaIcons($actor, $site, $clean, 'menu');
            $this->mediaIcons($actor, $site, [], 'menu-draft');
            $pageIds = [];
            foreach ([...$clean['header'], ...$clean['footer'], ...($clean['utility'] ?? []), ...($clean['rail'] ?? []), $clean['cta']] as $group) {
                $this->collectPages($group, $pageIds);
            }
            $routes = PageRoute::query()
                ->where('organization_id', $organization->id)
                ->where('site_id', $site->id)
                ->whereIn('page_id', array_keys($pageIds))
                ->get(['id', 'page_id', 'locale_id']);

            foreach ($languages as $locale) {
                $chain = array_map(fn (Locale $l): int => $l->id, $this->guard->resolveFallbackChain($locale));
                $target = function (string $href) use ($routes, $chain, $organization, $locale): array {
                    if (str_starts_with($href, 'page:')) {
                        $pageId = (int) substr($href, 5);
                        foreach ($chain as $localeId) {
                            $route = $routes->first(fn (PageRoute $r): bool => $r->page_id === $pageId && $r->locale_id === $localeId);
                            if ($route) {
                                return [$route->id, null];
                            }
                        }

                        return [null, null];
                    }
                    if (str_starts_with($href, '/') && ! MenuTree::isWorkspacePath($href)) {
                        return [null, MenuTree::publicBase($organization->slug, $locale->tag).$href];
                    }

                    return [null, $href];
                };

                foreach (MenuTree::PLACEMENTS as $placement) {
                    if (in_array($placement, MenuTree::SHORTCUTS, true) && ! array_key_exists($placement, $clean)) {
                        continue;
                    }
                    $menu = Menu::query()->firstOrCreate([
                        'organization_id' => $organization->id,
                        'site_id' => $site->id,
                        'locale_id' => $locale->id,
                        'placement' => $placement,
                    ]);
                    if ($placement === 'footer') {
                        $menu->forceFill(['tagline' => $clean['tagline'][$locale->tag] ?? ''])->save();
                    }
                    $roots = $placement === 'cta' ? [$clean['cta']] : $clean[$placement];
                    $this->writeMenu($organization, $menu, $roots, $locale->tag, $target, MenuTree::flat($placement) ? 2 : 0);
                }
            }

            $contacts = $site->contacts ?? [];
            $social = $site->social_links ?? [];
            foreach ($clean['contact'] as $key => $value) {
                if (in_array($key, MenuTree::CONTACT_FIELDS, true)) {
                    $contacts[$key] = $value;
                } else {
                    $social[$key] = $value;
                }
            }
            $site->forceFill(['contacts' => $contacts, 'social_links' => $social, 'menu_draft' => null])->save();
        });

        $this->audit->record($organization, $actor, 'menus.published', 'site', $site->id, [
            'languages' => $languages->pluck('tag')->all(),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $roots
     * @param  callable(string): array{0: int|null, 1: string|null}  $target
     */
    private function writeMenu(Organization $organization, Menu $menu, array $roots, string $tag, callable $target, int $startDepth): void
    {
        /** @var Collection<int, MenuItem> $existing */
        $existing = MenuItem::query()
            ->where('organization_id', $organization->id)
            ->where('menu_id', $menu->id)
            ->get();
        $byKey = $existing->keyBy(fn (MenuItem $item): string => $this->tree->keyOf($item));
        $kept = [];

        $write = function (array $node, ?int $parentId, int $position, int $depth) use (&$write, $organization, $menu, $tag, $target, $byKey, &$kept): void {
            [$routeId, $url] = $target((string) $node['href']);
            $item = $byKey->get($node['id']) ?? new MenuItem;
            $item->forceFill([
                'organization_id' => $organization->id,
                'menu_id' => $menu->id,
                'parent_id' => $parentId,
                'key' => $node['id'],
                'label' => $node['label'][$tag] ?? '',
                'description' => ($node['desc'][$tag] ?? '') !== '' ? $node['desc'][$tag] : null,
                'position' => $position,
                'icon_media' => $node['iconMedia'] ?? null, 'icon' => $node['icon'],
                'hidden' => $node['hidden'],
                'route_id' => $routeId,
                'external_url' => $url,
            ])->save();
            $kept[$item->id] = true;

            $children = $depth === 0 ? ($node['columns'] ?? []) : ($depth === 1 ? ($node['links'] ?? []) : []);
            foreach (array_values($children) as $index => $child) {
                $write($child, $item->id, $index, $depth + 1);
            }
        };

        foreach ($roots as $index => $root) {
            $write($root, null, $index, $startDepth);
        }

        // Remove what is no longer in the document, children before parents.
        $stale = $existing->filter(fn (MenuItem $item): bool => ! isset($kept[$item->id]))->keyBy('id');
        while ($stale->isNotEmpty()) {
            $parents = MenuItem::query()->where('organization_id', $organization->id)->where('menu_id', $menu->id)->whereIn('parent_id', $stale->map(fn (MenuItem $item): int => $item->id)->values()->all())->pluck('parent_id')->all();
            $leaves = $stale->filter(fn (MenuItem $item): bool => ! in_array($item->id, $parents, true));
            if ($leaves->isEmpty()) {
                throw ValidationException::withMessages(['menus' => 'The saved menu hierarchy needs review.']);
            }
            MenuItem::query()->where('organization_id', $organization->id)->where('menu_id', $menu->id)->whereIn('id', $leaves->map(fn (MenuItem $item): int => $item->id)->values()->all())->delete();
            $stale = $stale->except($leaves->map(fn (MenuItem $item): int => $item->id)->values()->all());
        }
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<int, true>  $pages
     */
    private function collectPages(array $node, array &$pages): void
    {
        if (str_starts_with((string) $node['href'], 'page:')) {
            $pages[(int) substr((string) $node['href'], 5)] = true;
        }
        foreach ([...($node['columns'] ?? []), ...($node['links'] ?? [])] as $child) {
            $this->collectPages($child, $pages);
        }
    }

    /** @param array<string,mixed> $tree
     * @return array<string,mixed>
     */
    private function mediaIcons(Membership $actor, Site $site, array $tree, string $group): array
    {
        $media = app(MediaSelections::class);
        $refs = [];
        $walk = function (array &$node) use (&$walk, &$refs, $actor, $media): void {
            if (isset($node['iconMedia']['id'])) {
                $node['iconMedia'] = $media->resolve($actor, 'website', (int) $node['iconMedia']['id']);
                $refs['icon-'.count($refs)] = $node['iconMedia']['version_id'];
            }
            foreach ($node as &$child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };
        $walk($tree);
        $media->sync($actor, 'site', $site->id, $group, $refs);

        return $tree;
    }

    /** Preserve configured placements when an older editor omits the new fields.
     * @param  array<string,mixed>  $document
     * @return array<string,mixed>
     */
    private function preserveShortcuts(array $document, Site $site, string $slug): array
    {
        if (array_key_exists('utility', $document) && array_key_exists('rail', $document)) {
            return $document;
        }
        $published = $this->tree->published($site, $slug);
        foreach (MenuTree::SHORTCUTS as $placement) {
            if (! array_key_exists($placement, $document) && array_key_exists($placement, $published)) {
                $document[$placement] = $published[$placement];
            }
        }

        return $document;
    }

    private function assertSite(Organization $organization, Site $site): void
    {
        abort_unless($site->organization_id === $organization->id, 404);
    }

    /**
     * Validates the document and keeps only known fields.
     *
     * @param  array<string, mixed>  $document
     * @param  list<string>  $tags
     * @return array{contact: array<string, string>, header: list<array<string, mixed>>, footer: list<array<string, mixed>>, tagline: array<string, string>, cta: array<string, mixed>, utility?: list<array<string,mixed>>, rail?: list<array<string,mixed>>}
     */
    private function normalise(array $document, array $tags, bool $publishing): array
    {
        $ids = [];
        $fail = fn (string $message) => throw ValidationException::withMessages(['menus' => $message]);

        $text = function (mixed $value, int $max) use ($tags, $fail): array {
            $out = [];
            foreach ($tags as $tag) {
                $v = is_array($value) && isset($value[$tag]) && is_string($value[$tag]) ? $value[$tag] : '';
                if (mb_strlen($v) > $max) {
                    $fail('Keep each label under '.$max.' characters.');
                }
                $out[$tag] = $v;
            }

            return $out;
        };

        $node = function (mixed $raw, int $depth, bool $isCta = false) use (&$node, &$ids, $text, $fail, $publishing, $tags): array {
            if (! is_array($raw)) {
                $fail('The menu structure is invalid.');
            }
            $id = $raw['id'] ?? null;
            if (! is_string($id) || preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id) !== 1 || isset($ids[$id])) {
                $fail('Each menu entry needs a unique id.');
            }
            $ids[$id] = true;
            $icon = $raw['icon'] ?? 'link';
            $href = $raw['href'] ?? '';
            if (! is_string($icon) || preg_match('/^[a-z0-9-]{1,60}$/', $icon) !== 1) {
                $fail('Choose an icon from the list.');
            }
            if (! is_string($href) || ! MenuTree::validHref($href)) {
                $fail('Choose a page or enter a valid site path or HTTPS address.');
            }
            $entry = [
                'id' => $id,
                'label' => $text($raw['label'] ?? [], 60),
                'desc' => $text($raw['desc'] ?? [], 160),
                'iconMedia' => isset($raw['iconMedia']['id']) ? ['id' => (int) $raw['iconMedia']['id']] : null, 'icon' => $icon,
                'href' => $href,
                'hidden' => (bool) ($raw['hidden'] ?? false),
            ];
            if ($publishing) {
                foreach ($tags as $tag) {
                    if (trim($entry['label'][$tag]) === '') {
                        $fail('Add the '.$tag.' label before publishing.');
                    }
                }
            }
            if (! $isCta && $depth < 2) {
                $key = $depth === 0 ? 'columns' : 'links';
                $children = $raw[$key] ?? [];
                if (! is_array($children) || count($children) > ($depth === 0 ? self::MAX_COLUMNS : self::MAX_LINKS)) {
                    $fail($depth === 0 ? 'A menu can hold up to 12 columns.' : 'A column can hold up to 50 links.');
                }
                $entry[$key] = array_values(array_map(fn (mixed $c): array => $node($c, $depth + 1), $children));
            }

            return $entry;
        };

        $zone = function (string $name) use ($document, $node, $fail): array {
            $groups = $document[$name] ?? [];
            if (! is_array($groups) || count($groups) > self::MAX_GROUPS) {
                $fail('Each location can hold up to 16 menus.');
            }

            if (MenuTree::flat($name)) {
                foreach ($groups as $group) {
                    if (is_array($group) && (! empty($group['columns']) || ! empty($group['links']))) {
                        $fail('Quick links cannot contain submenus.');
                    }
                }
            }

            return array_values(array_map(fn (mixed $g): array => $node($g, MenuTree::flat($name) ? 2 : 0), $groups));
        };

        $contact = [];
        $rawContact = is_array($document['contact'] ?? null) ? $document['contact'] : [];
        foreach (MenuTree::CONTACT_KEYS as $key) {
            $value = $rawContact[$key] ?? '';
            if (! is_string($value) || mb_strlen($value) > 350) {
                $fail('Use up to 350 characters per contact field.');
            }
            $contact[$key] = $value;
        }
        if ($contact['email'] !== '' && filter_var($contact['email'], FILTER_VALIDATE_EMAIL) === false && ! str_ends_with($contact['email'], '.example')) {
            $fail('Check the email field in Contact details.');
        }

        $clean = [
            'contact' => $contact,
            'header' => $zone('header'),
            'footer' => $zone('footer'),
            'tagline' => $text($document['tagline'] ?? [], 200),
            'cta' => $node($document['cta'] ?? null, 2, true),
        ];
        foreach (MenuTree::SHORTCUTS as $placement) {
            if (array_key_exists($placement, $document)) {
                $clean[$placement] = $zone($placement);
            }
        }

        return $clean;
    }
}
