<?php

namespace Modules\Learning\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Modules\Learning\Actions\CreateCurriculumNode;
use Modules\Learning\Actions\PublishCurriculumRelease;
use Modules\Learning\Actions\ReviewCurriculumTranslation;
use Modules\Learning\Actions\SaveCurriculumTranslation;
use Modules\Learning\Models\CurriculumNode;
use Modules\Learning\Services\AuthorResourcePreview;
use Modules\Learning\Services\CourseCovers;
use Modules\Learning\Services\CurriculumAuthority;
use Modules\Learning\Services\CurriculumWorkspace;
use Modules\Learning\Services\LearningCatalogue;
use Modules\Learning\Services\LearningMediaSpace;
use Modules\Learning\Services\LearningOverview;
use Symfony\Component\HttpFoundation\Response;

final readonly class CurriculumController
{
    public function __construct(private AccessControl $access, private CurriculumAuthority $authority) {}

    public function index(Request $request, Organization $organization, LearningOverview $workspace): Response
    {
        $this->actor($request, $organization);

        $valid = $request->validate(['search' => ['nullable', 'string', 'max:120'], 'kind' => ['nullable', 'in:all,programme,course'], 'cohorts' => ['nullable', 'in:all,live,none'], 'page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $locale = $this->authority->locale(app()->getLocale());

        return $this->page($request, 'learning/index', ['organization' => $this->organization($organization), 'overview' => $workspace->load($organization, $locale, trim($valid['search'] ?? ''), $valid['kind'] ?? 'all', $valid['cohorts'] ?? 'all', (int) ($valid['page'] ?? 1))]);
    }

    public function cover(Request $request, Organization $organization, string $release, string $node, CourseCovers $covers): Response
    {
        $actor = $this->actor($request, $organization);
        $valid = $request->validate(['locale' => ['required', 'string', 'max:24']]);
        $locale = $this->authority->locale($valid['locale']);
        $response = $covers->staff($organization->id, (int) $release, (int) $node, $locale, fn () => $this->access->activeMembership($actor->user, $organization) !== null && $this->access->hasPermission($actor->user, $organization, 'learning.manage'));
        abort_if($response === null, 404);

        return $response;
    }

    public function preview(Request $request, Organization $organization, string $node, string $resource, AuthorResourcePreview $previews): Response
    {
        $actor = $this->actor($request, $organization);
        $valid = $request->validate(['locale' => ['required', 'string', 'max:24'], 'revision' => ['required', 'integer', 'min:1']]);
        $locale = $this->authority->locale($valid['locale']);
        $response = $previews->preview($organization->id, (int) $node, $locale, (int) $valid['revision'], (int) $resource, $request->header('If-Range') === null ? $request->header('Range') : null, fn () => $this->access->activeMembership($actor->user, $organization) !== null && $this->access->hasPermission($actor->user, $organization, 'learning.manage'));
        abort_if($response === null, 404);

        return $response;
    }

    public function curriculum(Request $request, Organization $organization, CurriculumWorkspace $workspace, MediaSpaces $media, LearningCatalogue $catalogue): Response
    {
        $actor = $this->actor($request, $organization);
        $valid = $request->validate(['root' => ['nullable', 'integer', 'min:1'], 'node' => ['nullable', 'integer', 'min:1'], 'locale' => ['nullable', 'string', 'max:24'], 'search' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1', 'max:100'], 'kind' => ['nullable', 'in:all,programme,course'], 'delivery' => ['nullable', 'in:all,self_paced,cohort'], 'language' => ['nullable', 'string', 'max:24'], 'status' => ['nullable', 'in:all,published,draft'], 'perPage' => ['nullable', 'integer', 'in:6,12,24']]);
        $locale = $this->authority->locale($valid['locale'] ?? (app()->getLocale() === 'fr' ? 'fr' : 'en'));
        $root = isset($valid['root']) ? (int) $valid['root'] : null;
        $node = isset($valid['node']) ? (int) $valid['node'] : null;
        $search = trim($valid['search'] ?? '');
        $space = $root === null ? null : $media->findForOrganization($organization->id, 'learning');
        $mediaLibrary = LearningMediaSpace::isPrivate($space) ? $space?->id : null;

        return $this->page($request, 'learning/curriculum', ['organization' => $this->organization($organization), 'locale' => $locale, 'search' => $search, 'mediaLibrary' => $mediaLibrary, 'canPrepareMedia' => $this->access->hasPermission($actor->user, $organization, 'access.manage'), 'catalogue' => $root === null ? $catalogue->load($organization, $locale, $search, $valid['kind'] ?? 'all', $valid['delivery'] ?? 'all', $valid['language'] ?? 'all', $valid['status'] ?? 'all', (int) ($valid['page'] ?? 1), (int) ($valid['perPage'] ?? 6)) : ['rows' => [], 'total' => 0, 'page' => 1, 'lastPage' => 1]] + $workspace->selection($organization, $root, $node, $locale));
    }

    public function prepareMedia(Request $request, Organization $organization, MediaSpaces $media): RedirectResponse
    {
        $actor = $this->actor($request, $organization);
        DB::transaction(function () use ($organization, $actor, $media): void {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.manage');
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $existing = $media->findForOrganization($organization->id, 'learning');
            if ($existing !== null && ! LearningMediaSpace::isPrivate($existing)) {
                $this->authority->invalid('media', 'A different media space already uses this name.');
            }
            if ($media->ensureSpace($organization->id, $actor->id, LearningMediaSpace::definition()) <= 0 || ! LearningMediaSpace::isPrivate($media->findForOrganization($organization->id, 'learning'))) {
                $this->authority->invalid('media', 'Media library unavailable.');
            }
        });

        return back();
    }

    public function store(Request $request, Organization $organization, CreateCurriculumNode $create, SaveCurriculumTranslation $save): RedirectResponse
    {
        $actor = $this->actor($request, $organization);
        $valid = $request->validate(['parent' => ['nullable', 'integer', 'min:1'], 'kind' => ['required', 'string', 'max:16'], 'locale' => ['required', 'string', 'max:24'], 'title' => ['required', 'string', 'max:180']]);
        $node = DB::transaction(function () use ($organization, $actor, $valid, $create, $save): CurriculumNode {
            $node = $create->handle($organization, $actor, isset($valid['parent']) ? (int) $valid['parent'] : null, $valid['kind'], $valid['locale']);
            $save->handle($organization, $actor, $node->id, $valid['locale'], 0, $valid['title'], '');

            return $node;
        });

        return $this->back($organization, $node, $valid['locale']);
    }

    public function save(Request $request, Organization $organization, string $node, SaveCurriculumTranslation $save): RedirectResponse
    {
        $actor = $this->actor($request, $organization);
        $valid = $request->validate(['locale' => ['required', 'string', 'max:24'], 'revision' => ['required', 'integer', 'min:0'], 'title' => ['required', 'string', 'max:180'], 'notes' => ['nullable', 'string', 'max:16000'], 'content' => ['nullable', 'array']]);
        $save->handle($organization, $actor, (int) $node, $valid['locale'], (int) $valid['revision'], $valid['title'], $valid['notes'] ?? '', $valid['content'] ?? null);

        return $this->back($organization, $this->authority->node($organization, (int) $node), $valid['locale']);
    }

    public function review(Request $request, Organization $organization, string $node, ReviewCurriculumTranslation $review): RedirectResponse
    {
        $actor = $this->actor($request, $organization);
        $valid = $request->validate(['locale' => ['required', 'string', 'max:24'], 'revision' => ['required', 'integer', 'min:1']]);
        $review->handle($organization, $actor, (int) $node, $valid['locale'], (int) $valid['revision']);

        return $this->back($organization, $this->authority->node($organization, (int) $node), $valid['locale']);
    }

    public function release(Request $request, Organization $organization, string $root, PublishCurriculumRelease $publish): RedirectResponse
    {
        $actor = $this->actor($request, $organization);
        $valid = $request->validate(['locales' => ['required', 'array', 'min:1', 'max:12'], 'locales.*' => ['required', 'string', 'max:24'], 'revision' => ['required', 'integer', 'min:0']]);
        $publish->handle($organization, $actor, (int) $root, array_values($valid['locales']), (int) $valid['revision']);

        return $this->back($organization, $this->authority->node($organization, (int) $root), $valid['locales'][0]);
    }

    private function actor(Request $request, Organization $organization): Membership
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->hasPermission($user, $organization, 'learning.manage'), 403);
        $member = $this->access->activeMembership($user, $organization);
        abort_if($member === null, 403);

        return $member;
    }

    /** @return array<string, mixed> */
    private function organization(Organization $organization): array
    {
        return ['id' => $organization->id, 'name' => $organization->name, 'slug' => $organization->slug];
    }

    /** @param array<string, mixed> $props */
    private function page(Request $request, string $component, array $props): Response
    {
        $response = Inertia::render($component, $props)->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function back(Organization $organization, CurriculumNode $node, string $locale): RedirectResponse
    {
        $root = $node;
        for ($depth = 0; $depth < 4 && $root->parent_id !== null; $depth++) {
            $root = $this->authority->node($organization, $root->parent_id);
        }

        return to_route('learning.curriculum', ['organization' => $organization->slug, 'root' => $root->id, 'node' => $node->id, 'locale' => $locale]);
    }
}
