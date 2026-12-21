<?php

namespace Modules\Publishing\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Publishing\Actions\SaveLocaleBuilder;
use Modules\Publishing\Models\Site;

/** Writes for the Locale builder screen (publishing?view=locales). */
final class LocaleBuilderController
{
    public function __construct(private readonly AccessControl $access) {}

    public function saveDraft(Request $request, Organization $organization, SaveLocaleBuilder $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'publishing.manage'), 403);

        $data = $request->validate([
            'site_id' => ['required', 'integer', 'min:1'],
            'locales' => ['required', 'array', 'min:1', 'max:60'],
        ]);

        /** @var Site $site */
        $site = Site::query()->where('organization_id', $organization->id)->findOrFail((int) $data['site_id']);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        /** @var list<array<string, mixed>> $locales */
        $locales = $this->normaliseLocales(array_values($data['locales']));

        $action->saveDraft($organization, $actor, $site, $locales);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Saved locale draft']);

        return back();
    }

    public function publish(Request $request, Organization $organization, SaveLocaleBuilder $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'publishing.manage'), 403);
        abort_unless($this->access->hasPermission($request->user(), $organization, 'publishing.publish'), 403);

        $data = $request->validate([
            'site_id' => ['required', 'integer', 'min:1'],
            'locales' => ['required', 'array', 'min:1', 'max:60'],
        ]);

        /** @var Site $site */
        $site = Site::query()->where('organization_id', $organization->id)->findOrFail((int) $data['site_id']);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        /** @var list<array<string, mixed>> $locales */
        $locales = $this->normaliseLocales(array_values($data['locales']));

        $action->publish($organization, $actor, $site, $locales);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Published website locales']);

        return back();
    }

    /**
     * Restore empty strings converted to null by ConvertEmptyStringsToNull.
     *
     * @param  list<mixed>  $raw
     * @return list<array<string, mixed>>
     */
    private function normaliseLocales(array $raw): array
    {
        $out = [];
        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }
            foreach (['fallback', 'decimal', 'group'] as $key) {
                if (! array_key_exists($key, $item) || $item[$key] === null) {
                    $item[$key] = '';
                }
            }
            if (! array_key_exists('dictionary', $item) || $item['dictionary'] === null) {
                $item['dictionary'] = [];
            }
            /** @var array<string, mixed> $item */
            $out[] = $item;
        }

        return $out;
    }
}
