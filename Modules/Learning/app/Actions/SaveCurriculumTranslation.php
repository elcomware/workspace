<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\CurriculumTranslation;
use Modules\Learning\Services\CurriculumAuthority;
use Modules\Learning\Services\LearningMediaResources;
use Modules\Learning\Services\TeachingContent;

final readonly class SaveCurriculumTranslation
{
    public function __construct(private CurriculumAuthority $authority, private AuditTrail $audit, private TeachingContent $teaching, private LearningMediaResources $media) {}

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
            $previous = $current?->content;
            $sourceContent = $locale === $node->source_locale ? null : $source?->content;
            $validated = $content === null ? $previous : $this->teaching->validate($content);
            if (isset($validated['settings']['required']) || isset($validated['settings']['prerequisites'])) {
                if ($node->kind !== 'lesson') {
                    $this->authority->invalid('content.settings', 'Lesson access settings belong to a lesson.');
                }
                if ($locale !== $node->source_locale) {
                    // Shared policy is exclusively authored in the source locale.
                    unset($validated['settings']['required'], $validated['settings']['prerequisites']);
                }
            }
            if ($validated !== null && array_key_exists('native_resources', $validated)) {
                $validated['native_resources'] = $this->media->resolve($actor, $validated['native_resources'], array_values(array_merge($sourceContent['native_resources'] ?? [], $previous['native_resources'] ?? [])));
            } elseif (isset($previous['native_resources'])) {
                $validated['native_resources'] = $previous['native_resources'];
            }
            if ($validated !== null && array_key_exists('cover', $validated)) {
                if (! in_array($node->kind, ['programme', 'course'], true)) {
                    $this->authority->invalid('content.cover', 'Choose a cover for a programme or course.');
                }
                if ($validated['cover'] !== null) {
                    $validated['cover'] = $this->media->resolveCover($actor, $validated['cover'], $previous['cover'] ?? null, $sourceContent['cover'] ?? null);
                }
            } elseif (isset($previous['cover'])) {
                $validated['cover'] = $previous['cover'];
            }
            if ($validated !== null && strlen(json_encode($validated, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > 64000) {
                $this->authority->invalid('content', 'This release exceeds the content limit.');
            }
            $row->fill([
                'title' => $title, 'notes' => $notes, 'content' => $validated, 'revision' => $revision,
                'source_revision' => $locale === $node->source_locale ? $revision : $source?->revision,
                'state' => 'draft',
            ])->save();

            if (isset($validated['native_resources']) || isset($previous['native_resources']) || isset($validated['cover']) || isset($previous['cover'])) {
                $attachments = array_values($validated['native_resources'] ?? []);
                if (isset($validated['cover'])) {
                    $attachments[] = $validated['cover'];
                }
                $this->media->attach($actor, 'learning_curriculum_translation', $row->id, $attachments);
            }

            if ($locale === $node->source_locale) {
                (clone $translations)->where('locale', '!=', $locale)->update(['state' => 'needs_review', 'updated_at' => now()]);
            }
            $this->audit->record($organization, $actor, 'learning.translation_saved', 'learning_curriculum_node', $nodeId, ['locale' => $locale, 'revision' => $revision]);

            return $row;
        });
    }
}
