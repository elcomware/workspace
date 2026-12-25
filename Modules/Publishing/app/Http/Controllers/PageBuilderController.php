<?php

namespace Modules\Publishing\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Publishing\Actions\CreateBuilderPage;
use Modules\Publishing\Actions\SavePageLayout;
use Modules\Publishing\Actions\UnpublishPage;
use Modules\Publishing\Models\ContentBlock;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Menu;
use Modules\Publishing\Models\MenuItem;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Support\PageBuilderBlocks;
use Modules\Publishing\Support\PageBuilderOfferCta;

/** Writes of the page builder screen (publishing?view=pages). */
final class PageBuilderController
{
    public function __construct(private readonly AccessControl $access) {}

    public function store(Request $request, Organization $organization, CreateBuilderPage $action): RedirectResponse
    {
        $this->authorize($request, $organization, 'publishing.manage');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:125'],
            'french' => ['nullable', 'string', 'max:125'],
            'slug' => ['required', 'string', 'max:70', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            ...$this->sectionRules(),
        ]);

        $page = $action->handle(
            $organization,
            $this->membership($request),
            (string) $data['title'],
            isset($data['french']) ? (string) $data['french'] : null,
            (string) $data['slug'],
            array_values($data['blocks']),
        );

        return redirect()->route('publishing.index', ['organization' => $organization->slug, 'view' => 'pages', 'page' => $page->id])
            ->with('success', 'Created page draft · '.$data['title']);
    }

    public function saveDraft(Request $request, Organization $organization, Page $page, SavePageLayout $action): RedirectResponse
    {
        $this->authorize($request, $organization, 'publishing.manage');

        return $this->persist($request, $organization, $page, $action, false);
    }

    public function publish(Request $request, Organization $organization, Page $page, SavePageLayout $action): RedirectResponse
    {
        $this->authorize($request, $organization, 'publishing.manage');
        $this->authorize($request, $organization, 'publishing.publish');

        return $this->persist($request, $organization, $page, $action, true);
    }

    public function unpublish(Request $request, Organization $organization, Page $page, UnpublishPage $action): RedirectResponse
    {
        $this->authorize($request, $organization, 'publishing.publish');
        abort_unless($page->organization_id === $organization->id, 404);

        $action->handle($organization, $this->membership($request), $page);

        return back()->with('success', 'Page unpublished · '.$page->internal_name);
    }

    /** Draft preview: the newest revision of a locale route, rendered by the public page component. */
    public function preview(Request $request, Organization $organization, Page $page): Response
    {
        $this->authorize($request, $organization, 'publishing.manage');
        abort_unless($page->organization_id === $organization->id, 404);

        $lang = $request->query('lang') === 'fr' ? 'fr' : 'en';
        $routes = PageRoute::query()
            ->where('organization_id', $organization->id)
            ->where('page_id', $page->id)
            ->with('locale:id,tag,direction')
            ->get();
        $route = $routes->first(fn (PageRoute $r): bool => PageBuilderBlocks::language($r->locale->tag ?? '') === $lang)
            ?? $routes->first(fn (PageRoute $r): bool => PageBuilderBlocks::language($r->locale->tag ?? '') === 'en');
        abort_unless($route instanceof PageRoute, 404);

        /** @var PageVersion $version */
        $version = PageVersion::query()
            ->where('organization_id', $organization->id)
            ->where('route_id', $route->id)
            ->with('blocks')
            ->orderByDesc('revision')
            ->firstOrFail();
        /** @var Site $site */
        $site = Site::query()->where('organization_id', $organization->id)->findOrFail($route->site_id);
        /** @var Locale $locale */
        $locale = $route->locale;

        $menus = Menu::query()
            ->where('organization_id', $organization->id)
            ->where('site_id', $route->site_id)
            ->where('locale_id', $route->locale_id)
            ->with('items.route:id,path')
            ->get(['id', 'placement'])
            ->mapWithKeys(fn (Menu $menu): array => [
                $menu->placement => $menu->items->map(fn (MenuItem $item): array => [
                    'id' => $item->id,
                    'label' => $item->label,
                    'href' => $item->external_url ?? ($item->route
                        ? route('publishing.public.show', [
                            'organization' => $organization->slug,
                            'localeTag' => $locale->tag,
                            'path' => ltrim($item->route->path, '/'),
                        ])
                        : '#'),
                    'external' => $item->external_url !== null,
                ])->all(),
            ])
            ->all();

        return Inertia::render('publishing/public-page', [
            'organization' => $organization->only('name', 'slug'),
            'site' => ['name' => $site->name, 'hostname' => $site->hostname, 'contacts' => $site->contacts],
            'locale' => ['tag' => $locale->tag, 'direction' => $locale->direction],
            'usedFallback' => false,
            // This page-only variant remains the authorized saved preview; it
            // accepts no unsaved layout data from a public request.
            'previewCanvas' => $request->query('view') === 'canvas',
            'page' => [
                'title' => $version->title,
                'description' => $version->description,
                'revision' => $version->revision,
                'published_at' => $version->published_at?->toISOString(),
                'blocks' => $version->blocks
                    ->reject(fn (ContentBlock $b): bool => (bool) (((array) $b->settings)['hidden'] ?? false))
                    ->map(fn (ContentBlock $b): array => [
                        'id' => $b->id,
                        'kind' => $b->kind,
                        'settings' => $b->settings,
                        'body' => $b->body,
                    ])->values()->all(),
            ],
            'menus' => $menus,
        ]);
    }

    private function persist(Request $request, Organization $organization, Page $page, SavePageLayout $action, bool $publish): RedirectResponse
    {
        abort_unless($page->organization_id === $organization->id, 404);

        $data = $request->validate([
            'title' => ['nullable', 'array'],
            'title.en' => ['required_with:title', 'string', 'max:125'],
            'title.fr' => ['nullable', 'string', 'max:125'],
            'description' => ['sometimes', 'array:en,fr'],
            'description.en' => ['sometimes', 'nullable', 'string', 'max:320'],
            'description.fr' => ['sometimes', 'nullable', 'string', 'max:320'],
            ...$this->sectionRules(),
        ]);

        /** @var list<array<string, mixed>> $blocks */
        $blocks = is_array($data['blocks'] ?? null) ? array_values($data['blocks']) : [];
        if ($publish) {
            $hasVisible = false;
            foreach ($blocks as $block) {
                if ((bool) ($block['visible'] ?? false)) {
                    $hasVisible = true;
                    break;
                }
            }
            if (! $hasVisible) {
                return back()->withErrors(['blocks' => 'Show at least one section before publishing.']);
            }
        }

        /** @var array{en: string, fr?: string|null}|null $title */
        $title = $data['title'] ?? null;
        /** @var array{en?: string|null, fr?: string|null} $description */
        $description = $data['description'] ?? [];
        if ($description !== [] && $page->template !== 'custom') {
            throw ValidationException::withMessages(['description' => __('Edit the search description of a custom page.')]);
        }
        $action->handle($organization, $this->membership($request), $page, $title, $blocks, $publish, $description);

        $name = $title['en'] ?? $page->internal_name;

        return back()->with('success', ($publish ? 'Page published · ' : 'Page draft saved · ').$name);
    }

    /** @return array<string, mixed> */
    private function sectionRules(): array
    {
        $copy = [];
        foreach (['en', 'fr'] as $lang) {
            $copy["blocks.*.$lang"] = ['nullable', 'array'];
            foreach (['marker', 'title', 'action', 'alt'] as $field) {
                $copy["blocks.*.$lang.$field"] = ['nullable', 'string', 'max:250'];
            }
            $copy["blocks.*.$lang.text"] = ['nullable', 'string', 'max:8000'];
        }

        return [
            'blocks' => ['required', 'array', 'min:1', 'max:60'],
            'blocks.*.id' => ['required', 'string', 'max:64', 'distinct'],
            'blocks.*.kind' => ['required', Rule::in(['built-in', ...PageBuilderBlocks::CUSTOM_KINDS])],
            'blocks.*.section' => ['nullable', 'required_if:blocks.*.kind,built-in', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
            'blocks.*.visible' => ['required', 'boolean'],
            'blocks.*.icon' => ['nullable', 'string', 'max:40'],
            'blocks.*.media' => 'nullable|array|max:12',
            'blocks.*.media.*.id' => 'required|integer|min:1',
            'blocks.*.image' => ['nullable', 'string', 'max:40'],
            'blocks.*.href' => ['nullable', 'string', 'max:1790'],
            'blocks.*.offerCode' => ['nullable', 'string', 'max:80', 'regex:'.PageBuilderOfferCta::CODE],
            'blocks.*.pattern' => ['nullable', Rule::in(['none', 'grid', 'lines', 'dots'])],
            'blocks.*.tone' => ['nullable', Rule::in(['paper', 'ink', 'soft', 'gold'])],
            'blocks.*.flipped' => ['nullable', 'boolean'],
            'blocks.*.spacing' => ['nullable', Rule::in(PageBuilderBlocks::SPACINGS)],
            'blocks.*.align' => ['nullable', Rule::in(PageBuilderBlocks::ALIGNMENTS)],
            'blocks.*.anchor' => ['nullable', 'string', 'max:40', 'regex:/^[a-z][a-z0-9-]*$/'],
            ...$copy,
        ];
    }

    private function membership(Request $request): Membership
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        return $membership;
    }

    private function authorize(Request $request, Organization $organization, string $permission): void
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, $permission), 403);
    }
}
