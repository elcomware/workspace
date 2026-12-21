<?php

namespace Modules\Publishing\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Publishing\Models\ContentBlock;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;
use Modules\Publishing\Services\HierarchyGuard;

final class CreatePageWithDraft
{
    public function __construct(
        private readonly HierarchyGuard $guard,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * @param array{
     *   site_id: int,
     *   locale_id: int,
     *   parent_id?: int|null,
     *   kind: string,
     *   internal_name: string,
     *   template: string,
     *   path: string,
     *   title: string,
     *   description?: string|null,
     *   starter_body?: string|null
     * } $data
     */
    public function handle(Organization $organization, Membership $actor, array $data): PageVersion
    {
        if (! Site::query()->where('organization_id', $organization->id)->whereKey($data['site_id'])->exists()) {
            throw ValidationException::withMessages(['site_id' => 'Site must belong to this organisation.']);
        }

        $siteLocaleExists = SiteLocale::query()
            ->where('organization_id', $organization->id)
            ->where('site_id', $data['site_id'])
            ->where('locale_id', $data['locale_id'])
            ->where('enabled', true)
            ->exists();

        if (! $siteLocaleExists) {
            throw ValidationException::withMessages(['locale_id' => 'Enable this locale on the selected site first.']);
        }

        $parentId = $data['parent_id'] ?? null;
        if ($parentId !== null) {
            $parentOk = Page::query()
                ->where('organization_id', $organization->id)
                ->where('site_id', $data['site_id'])
                ->whereKey($parentId)
                ->exists();
            if (! $parentOk) {
                throw ValidationException::withMessages(['parent_id' => 'Parent page must belong to the same site.']);
            }
            if ($this->guard->pageParentCreatesCycle($organization, null, $parentId)) {
                throw ValidationException::withMessages(['parent_id' => 'Parent page creates a cycle.']);
            }
        }

        $normalizedPath = trim($data['path']);
        if ($normalizedPath === '') {
            $normalizedPath = '/';
        } elseif (! str_starts_with($normalizedPath, '/')) {
            $normalizedPath = '/'.$normalizedPath;
        }

        return DB::transaction(function () use ($organization, $actor, $data, $parentId, $normalizedPath): PageVersion {
            $page = Page::create([
                'organization_id' => $organization->id,
                'site_id' => $data['site_id'],
                'parent_id' => $parentId,
                'kind' => trim($data['kind']),
                'internal_name' => trim($data['internal_name']),
                'template' => trim($data['template']),
                'author_id' => $actor->id,
            ]);

            $route = PageRoute::create([
                'organization_id' => $organization->id,
                'site_id' => $data['site_id'],
                'page_id' => $page->id,
                'locale_id' => $data['locale_id'],
                'path' => $normalizedPath,
            ]);

            $version = PageVersion::create([
                'organization_id' => $organization->id,
                'route_id' => $route->id,
                'revision' => 1,
                'title' => trim($data['title']),
                'description' => isset($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null,
                'status' => 'draft',
                'published_at' => null,
                'author_id' => $actor->id,
                'review_id' => null,
            ]);

            ContentBlock::create([
                'organization_id' => $organization->id,
                'version_id' => $version->id,
                'position' => 0,
                'kind' => 'hero',
                'settings' => ['layout' => 'split', 'reducedMotionPoster' => true],
                'body' => ['heading' => trim($data['title']), 'text' => trim($data['starter_body'] ?? '')],
                'media_id' => null,
            ]);

            $this->audit->record($organization, $actor, 'page.created', 'page', $page->id, [
                'route_id' => $route->id,
                'path' => $normalizedPath,
            ]);

            return $version->load('blocks', 'route');
        });
    }
}
