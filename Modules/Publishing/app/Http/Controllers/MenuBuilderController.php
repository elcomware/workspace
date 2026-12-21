<?php

namespace Modules\Publishing\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Publishing\Actions\SaveMenuBuilder;
use Modules\Publishing\Models\Site;

/** Writes for the Menu builder screen (publishing?view=menus). */
final class MenuBuilderController
{
    public function __construct(private readonly AccessControl $access) {}

    public function saveDraft(Request $request, Organization $organization, SaveMenuBuilder $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'publishing.manage'), 403);

        $data = $request->validate([
            'site_id' => ['required', 'integer', 'min:1'],
            'menus' => ['required', 'array'],
        ]);

        /** @var Site $site */
        $site = Site::query()->where('organization_id', $organization->id)->findOrFail((int) $data['site_id']);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        /** @var array<string, mixed> $document */
        $document = $data['menus'];

        $action->saveDraft($organization, $actor, $site, $document);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Menu draft saved']);

        return back();
    }

    public function publish(Request $request, Organization $organization, SaveMenuBuilder $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'publishing.manage'), 403);
        abort_unless($this->access->hasPermission($request->user(), $organization, 'publishing.publish'), 403);

        $data = $request->validate([
            'site_id' => ['required', 'integer', 'min:1'],
            'menus' => ['required', 'array'],
        ]);

        /** @var Site $site */
        $site = Site::query()->where('organization_id', $organization->id)->findOrFail((int) $data['site_id']);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        /** @var array<string, mixed> $document */
        $document = $data['menus'];

        $action->publish($organization, $actor, $site, $document);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Menus published']);

        return back();
    }
}
