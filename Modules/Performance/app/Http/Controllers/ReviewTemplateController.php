<?php

namespace Modules\Performance\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Performance\Actions\PublishReviewTemplate;
use Modules\Performance\Actions\SaveReviewTemplateDraft;
use Modules\Performance\Services\ReviewTemplateWorkspace;
use Modules\Performance\Support\ReviewRichText;
use Modules\Performance\Support\ReviewTemplateAuthorizer;

final class ReviewTemplateController
{
    public function __construct(private readonly ReviewTemplateAuthorizer $authorizer) {}

    public function index(Request $request, Organization $organization, ReviewTemplateWorkspace $workspace): Response
    {
        $this->authorizer->manager($organization, $this->actor($request));
        $valid = $request->validate(['template' => ['nullable', 'integer', 'min:1'], 'version' => ['nullable', 'integer', 'min:1']]);
        abort_if(isset($valid['version']) && ! isset($valid['template']), 404);

        return Inertia::render('performance/templates', ['organization' => ['id' => $organization->id, 'name' => $organization->name, 'slug' => $organization->slug]] + $workspace->forOrganization(
            $organization->id,
            isset($valid['template']) ? (int) $valid['template'] : null,
            isset($valid['version']) ? (int) $valid['version'] : null,
        ));
    }

    public function store(Request $request, Organization $organization, SaveReviewTemplateDraft $save): RedirectResponse
    {
        return $this->save($request, $organization, $save, null);
    }

    public function update(Request $request, Organization $organization, string $template, SaveReviewTemplateDraft $save): RedirectResponse
    {
        return $this->save($request, $organization, $save, (int) $template);
    }

    public function publish(Request $request, Organization $organization, string $template, PublishReviewTemplate $publish): RedirectResponse
    {
        $actor = $this->actor($request);
        $this->authorizer->manager($organization, $actor);
        $valid = $request->validate(['revision' => ['required', 'integer', 'min:0']]);
        $version = $publish->handle($organization, $actor, (int) $template, (int) $valid['revision']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Review template published')]);

        return to_route('performance.templates.index', ['organization' => $organization->slug, 'template' => $template, 'version' => $version->id]);
    }

    public function previewAnswer(Request $request, Organization $organization, ReviewRichText $richText): JsonResponse
    {
        $this->authorizer->manager($organization, $this->actor($request));
        $valid = $request->validate(['content' => ['required', 'array']]);

        return response()->json(['content' => $richText->validate($valid['content'], false)])->header('Cache-Control', 'private, no-store');
    }

    private function save(Request $request, Organization $organization, SaveReviewTemplateDraft $save, ?int $id): RedirectResponse
    {
        $actor = $this->actor($request);
        $this->authorizer->manager($organization, $actor);
        $valid = $request->validate(['revision' => ['required', 'integer', 'min:0'], 'definition' => ['required', 'array']]);
        $draft = $save->handle($organization, $actor, $id, (int) $valid['revision'], $valid['definition']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Template draft saved')]);

        return to_route('performance.templates.index', ['organization' => $organization->slug, 'template' => $draft->id]);
    }

    private function actor(Request $request): Membership
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        return $membership;
    }
}
