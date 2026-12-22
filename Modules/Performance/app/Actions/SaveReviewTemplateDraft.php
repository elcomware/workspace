<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\ReviewTemplate;
use Modules\Performance\Support\ReviewTemplateAuthorizer;
use Modules\Performance\Support\ReviewTemplateDefinition;

final class SaveReviewTemplateDraft
{
    public function __construct(
        private readonly ReviewTemplateAuthorizer $authorizer,
        private readonly ReviewTemplateDefinition $definitions,
        private readonly AuditTrail $audit,
    ) {}

    /** @param array<string, mixed> $definition */
    public function handle(Organization $organization, Membership $actor, ?int $templateId, int $expectedRevision, array $definition): ReviewTemplate
    {
        $manager = $this->authorizer->manager($organization, $actor);
        $clean = $this->definitions->validate($definition, false);

        return DB::transaction(function () use ($organization, $manager, $templateId, $expectedRevision, $clean): ReviewTemplate {
            if ($templateId === null) {
                if ($expectedRevision !== 0) {
                    $this->stale();
                }
                $template = ReviewTemplate::create([
                    'organization_id' => $organization->id, 'created_by' => $manager->id,
                    'draft_revision' => 1, 'draft_definition' => $clean,
                ]);
            } else {
                $template = ReviewTemplate::query()->where('organization_id', $organization->id)->whereKey($templateId)->lockForUpdate()->firstOrFail();
                if ($template->draft_revision !== $expectedRevision) {
                    $this->stale();
                }
                $template->update(['draft_revision' => $expectedRevision + 1, 'draft_definition' => $clean]);
            }
            $this->audit->record($organization, $manager, 'performance.template_draft_saved', 'review_template', $template->id, ['revision' => $template->draft_revision]);

            return $template;
        });
    }

    private function stale(): never
    {
        throw ValidationException::withMessages(['draft_revision' => __('The review template changed. Refresh before editing.')]);
    }
}
