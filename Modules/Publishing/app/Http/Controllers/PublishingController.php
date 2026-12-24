<?php

namespace Modules\Publishing\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\CmsPreviewTranslations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Publishing\Actions\AttachQuestionnaire;
use Modules\Publishing\Actions\CreateLocale;
use Modules\Publishing\Actions\CreatePageWithDraft;
use Modules\Publishing\Actions\CreateSite;
use Modules\Publishing\Actions\PublishPageVersion;
use Modules\Publishing\Actions\SaveMenuAndItems;
use Modules\Publishing\Actions\SavePageVersion;
use Modules\Publishing\Actions\SyncSiteLocale;
use Modules\Publishing\Models\Menu;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\Questionnaire;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Queries\CmsScreenData;
use Modules\Publishing\Queries\LocalesScreenData;
use Modules\Publishing\Queries\MenusScreenData;
use Modules\Publishing\Queries\PageBuilderScreenData;
use Modules\Publishing\Queries\PublishingDashboardData;

final class PublishingController
{
    public function __construct(private readonly AccessControl $access) {}

    public function index(
        Request $request,
        Organization $organization,
        PublishingDashboardData $data,
        CmsScreenData $cms,
        PageBuilderScreenData $pageBuilder,
        MenusScreenData $menus,
        LocalesScreenData $locales,
    ): Response {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        // A full Inertia visit selects one workspace; avoid querying unrelated builders.
        $view = match ($request->query('view')) {
            'pages' => 'pages',
            'menus' => 'menus',
            'locales' => 'locales',
            default => 'cms',
        };
        $screen = match ($view) {
            'pages' => [
                'cms' => $cms->forOrganization($organization, $membership),
                'pageBuilder' => $pageBuilder->forOrganization($organization, $membership),
            ],
            'menus' => ['menuBuilder' => $menus->forOrganization($organization, $membership)],
            'locales' => ['localeBuilder' => $locales->forOrganization($organization, $membership)],
            default => ['cms' => $cms->forOrganization($organization, $membership)],
        };

        return Inertia::render('publishing/index', [
            ...$data->forOrganization($organization, $membership),
            'view' => $view,
            ...$screen,
            ...($view === 'cms' ? ['cmsPreviewTranslations' => CmsPreviewTranslations::both()] : []),
        ]);
    }

    public function storeLocale(Request $request, Organization $organization, CreateLocale $action): RedirectResponse
    {
        $this->authorizePermission($request, $organization, 'publishing.manage');

        $request->validate([
            'tag' => ['required', 'string', 'max:35', Rule::unique('locales', 'tag')->where('organization_id', $organization->id)],
            'direction' => ['required', 'in:ltr,rtl'],
            'currency' => ['required', 'string', 'size:3'],
            'timezone' => ['required', 'timezone', 'max:64'],
            'decimal_mark' => ['required', 'string', 'max:8'],
            'group_mark' => ['required', 'string', 'max:8'],
            'precision_digits' => ['required', 'integer', 'min:0', 'max:10'],
            'date_pattern' => ['required', 'string', 'max:64'],
            'percent_pattern' => ['required', 'string', 'max:48'],
            'fallback_id' => ['nullable', 'integer', 'min:1'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'tag' => $request->string('tag')->toString(),
            'direction' => $request->string('direction')->toString(),
            'currency' => $request->string('currency')->toString(),
            'timezone' => $request->string('timezone')->toString(),
            'decimal_mark' => $request->string('decimal_mark')->toString(),
            'group_mark' => $request->string('group_mark')->toString(),
            'precision_digits' => $request->integer('precision_digits'),
            'date_pattern' => $request->string('date_pattern')->toString(),
            'percent_pattern' => $request->string('percent_pattern')->toString(),
            'fallback_id' => $request->filled('fallback_id') ? $request->integer('fallback_id') : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Locale added.']);

        return back();
    }

    public function storeSite(Request $request, Organization $organization, CreateSite $action): RedirectResponse
    {
        $this->authorizePermission($request, $organization, 'publishing.manage');

        $request->validate([
            'hostname' => ['required', 'string', 'max:253', Rule::unique('sites', 'hostname')->where('organization_id', $organization->id)],
            'default_locale_id' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $contacts = [];
        if ($request->filled('email')) {
            $contacts['email'] = $request->string('email')->toString();
        }
        if ($request->filled('phone')) {
            $contacts['phone'] = $request->string('phone')->toString();
        }

        $action->handle($organization, $actor, [
            'hostname' => $request->string('hostname')->toString(),
            'default_locale_id' => $request->integer('default_locale_id'),
            'name' => $request->string('name')->toString(),
            'contacts' => $contacts,
            'social_links' => [],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Site created.']);

        return back();
    }

    public function toggleSiteLocale(Request $request, Organization $organization, Site $site, SyncSiteLocale $action): RedirectResponse
    {
        $this->authorizePermission($request, $organization, 'publishing.manage');

        $request->validate([
            'locale_id' => ['required', 'integer', 'min:1'],
            'enabled' => ['required', 'boolean'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $site, $request->integer('locale_id'), $request->boolean('enabled'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Site locale updated.']);

        return back();
    }

    public function storePage(Request $request, Organization $organization, CreatePageWithDraft $action): RedirectResponse
    {
        $this->authorizePermission($request, $organization, 'publishing.manage');

        $request->validate([
            'site_id' => ['required', 'integer', 'min:1'],
            'locale_id' => ['required', 'integer', 'min:1'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'kind' => ['required', 'string', 'max:32'],
            'internal_name' => ['required', 'string', 'max:180'],
            'template' => ['required', 'string', 'max:64'],
            'path' => ['required', 'string', 'max:512'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:320'],
            'starter_body' => ['nullable', 'string', 'max:5000'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'site_id' => $request->integer('site_id'),
            'locale_id' => $request->integer('locale_id'),
            'parent_id' => $request->filled('parent_id') ? $request->integer('parent_id') : null,
            'kind' => $request->string('kind')->toString(),
            'internal_name' => $request->string('internal_name')->toString(),
            'template' => $request->string('template')->toString(),
            'path' => $request->string('path')->toString(),
            'title' => $request->string('title')->toString(),
            'description' => $request->filled('description') ? $request->string('description')->toString() : null,
            'starter_body' => $request->filled('starter_body') ? $request->string('starter_body')->toString() : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Page draft created.']);

        return back();
    }

    public function storeVersion(Request $request, Organization $organization, PageRoute $pageRoute, SavePageVersion $action): RedirectResponse
    {
        $this->authorizePermission($request, $organization, 'publishing.manage');

        $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:320'],
            'status' => ['nullable', 'in:draft,review,scheduled'],
            'block_kind' => ['nullable', 'string', 'max:40'],
            'block_heading' => ['nullable', 'string', 'max:200'],
            'block_text' => ['nullable', 'string', 'max:10000'],
            'block_layout' => ['nullable', 'in:split,film,slideshow,still'],
            'media_id' => ['nullable', 'integer', 'min:1'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $pageRoute, [
            'title' => $request->string('title')->toString(),
            'description' => $request->filled('description') ? $request->string('description')->toString() : null,
            'status' => $request->filled('status') ? $request->string('status')->toString() : 'draft',
            'block_kind' => $request->filled('block_kind') ? $request->string('block_kind')->toString() : 'hero',
            'block_heading' => $request->filled('block_heading') ? $request->string('block_heading')->toString() : null,
            'block_text' => $request->filled('block_text') ? $request->string('block_text')->toString() : null,
            'block_layout' => $request->filled('block_layout') ? $request->string('block_layout')->toString() : 'split',
            'media_id' => $request->filled('media_id') ? $request->integer('media_id') : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'New draft revision saved.']);

        return back();
    }

    public function publishVersion(Request $request, Organization $organization, PageVersion $pageVersion, PublishPageVersion $action): RedirectResponse
    {
        $this->authorizePermission($request, $organization, 'publishing.publish');

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $pageVersion);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Page version published.']);

        return back();
    }

    public function storeMenu(Request $request, Organization $organization, SaveMenuAndItems $action): RedirectResponse
    {
        $this->authorizePermission($request, $organization, 'publishing.manage');

        $request->validate([
            'site_id' => ['required', 'integer', 'min:1'],
            'locale_id' => ['required', 'integer', 'min:1'],
            'placement' => ['required', 'string', 'max:40'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->ensureMenu(
            $organization,
            $actor,
            $request->integer('site_id'),
            $request->integer('locale_id'),
            $request->string('placement')->toString(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Menu ready.']);

        return back();
    }

    public function storeMenuItem(Request $request, Organization $organization, Menu $menu, SaveMenuAndItems $action): RedirectResponse
    {
        $this->authorizePermission($request, $organization, 'publishing.manage');

        $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'icon' => ['nullable', 'string', 'max:60'],
            'route_id' => ['nullable', 'integer', 'min:1'],
            'external_url' => ['nullable', 'url', 'max:2048'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->addItem($organization, $actor, $menu, [
            'label' => $request->string('label')->toString(),
            'parent_id' => $request->filled('parent_id') ? $request->integer('parent_id') : null,
            'icon' => $request->filled('icon') ? $request->string('icon')->toString() : null,
            'route_id' => $request->filled('route_id') ? $request->integer('route_id') : null,
            'external_url' => $request->filled('external_url') ? $request->string('external_url')->toString() : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Menu item added.']);

        return back();
    }

    public function storeQuestionnaire(Request $request, Organization $organization, PageVersion $pageVersion, AttachQuestionnaire $action): RedirectResponse
    {
        $this->authorizePermission($request, $organization, 'publishing.manage');

        $request->validate([
            'title' => ['required', 'string', 'max:160'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->createQuestionnaire($organization, $actor, $pageVersion, $request->string('title')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Questionnaire created.']);

        return back();
    }

    public function storeQuestion(Request $request, Organization $organization, Questionnaire $questionnaire, AttachQuestionnaire $action): RedirectResponse
    {
        $this->authorizePermission($request, $organization, 'publishing.manage');

        $request->validate([
            'prompt' => ['required', 'string', 'max:500'],
            'kind' => ['required', 'string', 'max:24'],
            'required' => ['sometimes', 'boolean'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->addQuestion($organization, $actor, $questionnaire, [
            'prompt' => $request->string('prompt')->toString(),
            'kind' => $request->string('kind')->toString(),
            'required' => $request->boolean('required'),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Question added.']);

        return back();
    }

    private function authorizePermission(Request $request, Organization $organization, string $permission): void
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, $permission), 403);
    }
}
