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
use Modules\Publishing\Actions\SaveCmsEntry;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Services\CmsEntries;

/** Website CMS records (prototype office/CMS.tsx): create, save a draft, publish, unpublish. */
final class CmsEntryController
{
    public function __construct(private readonly AccessControl $access) {}

    public function store(Request $request, Organization $organization, SaveCmsEntry $action): RedirectResponse
    {
        $data = $this->validated($request, $organization, ['work', 'article']);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');

        $page = $action->handle($organization, $actor, null, $data['kind'], $data['content'], $data['action']);
        $this->toast($data['action'], $data['content']);

        return redirect()->route('publishing.index', ['organization' => $organization->slug, 'open' => $page->id]);
    }

    public function update(Request $request, Organization $organization, Page $page, SaveCmsEntry $action): RedirectResponse
    {
        abort_unless($page->organization_id === $organization->id, 404);
        $kind = CmsEntries::kindOf($page);
        abort_if($kind === null, 404);

        $data = $this->validated($request, $organization, null);
        abort_if($data['action'] === 'hide' && in_array($kind, ['home', 'story', 'service'], true), 422);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');

        $action->handle($organization, $actor, $page, $kind, $data['content'], $data['action']);
        $this->toast($data['action'], $data['content']);

        return redirect()->route('publishing.index', ['organization' => $organization->slug, 'open' => $page->id]);
    }

    /**
     * @param  list<string>|null  $kinds  kinds allowed on creation
     * @return array{kind: string, action: 'draft'|'publish'|'hide', content: array<string, mixed>}
     */
    private function validated(Request $request, Organization $organization, ?array $kinds): array
    {
        $copy = fn (string $lang): array => [
            "content.$lang" => ['required', 'array'],
            "content.$lang.title" => ['present', 'nullable', 'string', 'max:200'],
            "content.$lang.summary" => ['present', 'nullable', 'string', 'max:320'],
            "content.$lang.body" => ['present', 'nullable', 'string', 'max:20000'],
        ];
        $data = $request->validate([
            'kind' => $kinds === null ? ['nullable'] : ['required', Rule::in($kinds)],
            'action' => ['required', Rule::in(['draft', 'publish', 'hide'])],
            'content' => ['required', 'array'],
            ...$copy('en'),
            ...$copy('fr'),
            ...collect(CmsEntries::LANGS)->flatMap(fn (string $lang): array => collect(CmsEntries::PROMOTION_FIELDS)->mapWithKeys(fn (int $limit, string $field): array => ["content.$lang.$field" => ['sometimes', 'nullable', 'string', 'max:'.$limit]])->all())->all(),
            'content.cover.id' => 'nullable|integer|min:1', 'content.og.id' => 'nullable|integer|min:1', 'content.image' => ['required', Rule::in(CmsEntries::IMAGES)],
            'content.service' => ['required', Rule::in(CmsEntries::SERVICES)],
            'content.icon' => ['nullable', 'string', 'max:40'],
            'content.category' => ['nullable', Rule::in(CmsEntries::CATEGORIES)],
            'content.heroStyle' => ['nullable', Rule::in(CmsEntries::HERO_STYLES)],
            'content.heroShade' => ['nullable', 'integer', 'min:30', 'max:85'],
            'content.price' => ['nullable', 'integer', 'min:0'],
        ]);

        $permission = $data['action'] === 'draft' ? 'publishing.manage' : 'publishing.publish';
        abort_unless($this->access->hasPermission($request->user(), $organization, $permission), 403);

        foreach (CmsEntries::LANGS as $lang) {
            foreach (['title', 'summary', 'body'] as $field) {
                $data['content'][$lang][$field] = (string) ($data['content'][$lang][$field] ?? '');
            }
        }
        if ($data['action'] === 'publish') {
            foreach (CmsEntries::LANGS as $lang) {
                foreach (['title', 'summary'] as $field) {
                    if (trim($data['content'][$lang][$field]) === '') {
                        throw ValidationException::withMessages(["content.$lang.$field" => 'Complete both languages before publishing.']);
                    }
                }
            }
        }

        return ['kind' => (string) ($data['kind'] ?? ''), 'action' => $data['action'], 'content' => $data['content']];
    }

    /** @param  array<string, mixed>  $content */
    private function toast(string $action, array $content): void
    {
        $title = trim((string) ($content['en']['title'] ?: $content['fr']['title'])) ?: 'Untitled';
        $outcome = match ($action) {
            'publish' => 'Published',
            'hide' => 'Unpublished',
            default => 'Draft saved',
        };
        Inertia::flash('toast', ['type' => 'success', 'message' => $outcome.' · '.$title]);
    }
}
