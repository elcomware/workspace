<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\CurriculumTranslation;
use Modules\Learning\Services\CurriculumAuthority;
use Modules\Learning\Services\TeachingContent;

final readonly class SaveCurriculumTranslation
{
    public function __construct(private CurriculumAuthority $authority, private AuditTrail $audit, private TeachingContent $teaching) {}

    /** @param array<string,mixed>|null $content */
    public function handle(Organization $organization, Membership $actor, int $nodeId, string $locale, int $expectedRevision, string $title, string $notes, ?array $content = null): CurriculumTranslation
    {
        return DB::transaction(function () use ($organization, $actor, $nodeId, $locale, $expectedRevision, $title, $notes, $content): CurriculumTranslation {
            $actor = $this->authority->lock($organization, $actor);
            $node = $this->authority->node($organization, $nodeId);
            $locale = $this->authority->locale($locale);
            $title = trim($title);
            if ($title === '' || mb_strlen($title) > 180 || strlen($notes) > 16000) {
                $this->authority->invalid('title', 'Enter a title and notes within the allowed length.');
            }
            $translations = CurriculumTranslation::query()->where('organization_id', $organization->id)->where('node_id', $nodeId);
            $current = (clone $translations)->where('locale', $locale)->first();
            if (($current->revision ?? 0) !== $expectedRevision) {
                $this->authority->invalid('revision', 'This translation has changed. Reload it before saving.');
            }
            if ($current === null && (clone $translations)->count() >= CurriculumAuthority::MAX_LOCALES) {
                $this->authority->invalid('locale', 'This item has reached its language limit.');
            }
            $source = (clone $translations)->where('locale', $node->source_locale)->first();
            $revision = $expectedRevision + 1;
            if ($locale !== $node->source_locale && $source === null) {
                $this->authority->invalid('locale', 'Save the source language first.');
            }
            $row = $current ?? new CurriculumTranslation([
                'organization_id' => $organization->id,
                'node_id' => $nodeId,
                'locale' => $locale,
            ]);
            $row->fill([
                'title' => $title, 'notes' => $notes, 'content' => $content === null ? $current?->content : $this->teaching->validate($content), 'revision' => $revision,
                'source_revision' => $locale === $node->source_locale ? $revision : $source?->revision,
                'state' => 'draft',
            ])->save();

            if ($locale === $node->source_locale) {
                (clone $translations)->where('locale', '!=', $locale)->update(['state' => 'needs_review', 'updated_at' => now()]);
            }
            $this->audit->record($organization, $actor, 'learning.translation_saved', 'learning_curriculum_node', $nodeId, ['locale' => $locale, 'revision' => $revision]);

            return $row;
        });
    }
}
