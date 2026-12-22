<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\ReviewTemplate;
use Modules\Performance\Models\ReviewTemplateVersion;
use Modules\Performance\Support\ReviewTemplateAuthorizer;
use Modules\Performance\Support\ReviewTemplateDefinition;

final class PublishReviewTemplate
{
    public function __construct(
        private readonly ReviewTemplateAuthorizer $authorizer,
        private readonly ReviewTemplateDefinition $definitions,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(Organization $organization, Membership $actor, int $templateId, int $expectedRevision): ReviewTemplateVersion
    {
        $manager = $this->authorizer->manager($organization, $actor);

        return DB::transaction(function () use ($organization, $manager, $templateId, $expectedRevision): ReviewTemplateVersion {
            $template = ReviewTemplate::query()->where('organization_id', $organization->id)->whereKey($templateId)->lockForUpdate()->firstOrFail();
            if ($template->draft_revision !== $expectedRevision || $template->draft_definition === null) {
                throw ValidationException::withMessages(['draft_revision' => __('The review template changed. Refresh before editing.')]);
            }
            $definition = $this->definitions->validate($template->draft_definition);
            $next = (int) ReviewTemplateVersion::query()->where('organization_id', $organization->id)->where('template_id', $template->id)->max('version') + 1;
            $version = ReviewTemplateVersion::create([
                'organization_id' => $organization->id, 'template_id' => $template->id, 'version' => $next,
                'definition' => $definition, 'published_by' => $manager->id, 'published_at' => now(),
            ]);
            $template->update(['draft_definition' => null, 'draft_revision' => $expectedRevision + 1]);
            $this->audit->record($organization, $manager, 'performance.template_published', 'review_template_version', $version->id, ['template_id' => $template->id, 'version' => $next]);

            return $version;
        });
    }
}
