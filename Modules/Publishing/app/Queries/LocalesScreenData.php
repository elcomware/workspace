<?php

namespace Modules\Publishing\Queries;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Services\CmsEntries;
use Modules\Publishing\Services\LocaleConfigs;
use Modules\Publishing\Services\MenuTree;

/** Inertia props for the Locale builder screen (prototype office/Locales.tsx). */
final class LocalesScreenData
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly LocaleConfigs $configs,
        private readonly MenuTree $menus,
    ) {}

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership): array
    {
        $site = Site::query()->where('organization_id', $organization->id)->orderBy('id')->first();
        if ($site === null) {
            return [
                'siteId' => null,
                'defaultLocaleId' => '',
                'draft' => [],
                'published' => [],
                'phrases' => [],
                'publicBase' => '/site/'.$organization->slug,
                'canPublish' => false,
            ];
        }

        $published = $this->configs->published($site);
        $rawDraft = $site->getAttribute('locale_draft');
        $decodedDraft = is_string($rawDraft) ? json_decode($rawDraft, true) : (is_array($rawDraft) ? $rawDraft : null);
        $draft = is_array($decodedDraft) && $decodedDraft !== []
            ? array_values($decodedDraft)
            : $published;

        $phrases = $this->collectPhrases($organization, $site);
        $permissions = $this->access->effectivePermissionCodes($membership);
        $canPublish = in_array('publishing.publish', $permissions, true) || in_array('access.manage', $permissions, true);

        return [
            'siteId' => $site->id,
            'defaultLocaleId' => (string) $site->default_locale_id,
            'draft' => $draft,
            'published' => $published,
            'phrases' => $phrases,
            'publicBase' => '/site/'.$organization->slug,
            'canPublish' => $canPublish,
        ];
    }

    /** @return list<string> */
    private function collectPhrases(Organization $organization, Site $site): array
    {
        $set = [];
        $add = static function (mixed $value) use (&$set): void {
            if (! is_string($value)) {
                return;
            }
            $parts = preg_split('/\n+/', $value);
            if (! is_array($parts)) {
                return;
            }
            foreach ($parts as $part) {
                $clean = trim((string) preg_replace('/\s+/', ' ', $part));
                if ($clean !== '') {
                    $set[$clean] = true;
                }
            }
        };

        $menuDoc = $this->menus->published($site, $organization->slug);
        foreach ([...$menuDoc['header'], ...$menuDoc['footer'], ...($menuDoc['utility'] ?? []), ...($menuDoc['rail'] ?? []), $menuDoc['cta']] as $group) {
            foreach ((array) ($group['label'] ?? []) as $v) {
                $add($v);
            }
            foreach ((array) ($group['desc'] ?? []) as $v) {
                $add($v);
            }
            foreach ((array) ($group['columns'] ?? []) as $column) {
                if (! is_array($column)) {
                    continue;
                }
                foreach ((array) ($column['label'] ?? []) as $v) {
                    $add($v);
                }
                foreach ((array) ($column['links'] ?? []) as $link) {
                    if (! is_array($link)) {
                        continue;
                    }
                    foreach ((array) ($link['label'] ?? []) as $v) {
                        $add($v);
                    }
                    foreach ((array) ($link['desc'] ?? []) as $v) {
                        $add($v);
                    }
                }
            }
        }
        foreach ($menuDoc['tagline'] as $v) {
            $add($v);
        }

        $pages = Page::query()
            ->where('organization_id', $organization->id)
            ->where('site_id', $site->id)
            ->with(['routes.versions'])
            ->get();
        foreach ($pages as $page) {
            foreach ($page->routes as $route) {
                $live = $route->versions->firstWhere('status', 'published');
                if ($live === null) {
                    continue;
                }
                if ($live->title !== CmsEntries::UNTITLED) {
                    $add($live->title);
                }
                $add($live->description);
            }
        }

        return array_slice(array_keys($set), 0, 200);
    }
}
