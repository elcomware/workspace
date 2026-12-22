<?php

namespace Modules\Performance\Services;

use Illuminate\Support\Facades\DB;
use Modules\Performance\Models\ReviewTemplate;
use Modules\Performance\Models\ReviewTemplateVersion;

final class ReviewTemplateWorkspace
{
    /** @return array<string, mixed> */
    public function forOrganization(int $organizationId, ?int $templateId, ?int $versionId): array
    {
        // Only list labels/version metadata, never the complete definition of every template.
        $latest = DB::table('review_template_versions')
            ->where('organization_id', $organizationId)
            ->select('template_id')->selectRaw('max(version) as version')->groupBy('template_id');
        $templates = DB::table('review_templates as t')
            ->where('t.organization_id', $organizationId)
            ->leftJoinSub($latest, 'latest', fn ($join) => $join->on('latest.template_id', '=', 't.id'))
            ->leftJoin('review_template_versions as v', function ($join): void {
                $join->on('v.organization_id', '=', 't.organization_id')
                    ->on('v.template_id', '=', 't.id')->on('v.version', '=', 'latest.version');
            })
            ->select([
                't.id', 't.draft_revision', 't.updated_at', 'v.version',
                't.draft_definition->name->en as draft_en', 't.draft_definition->name->fr as draft_fr',
                'v.definition->name->en as published_en', 'v.definition->name->fr as published_fr',
            ])->selectRaw('case when t.draft_definition is null then 0 else 1 end as has_draft')
            ->orderByDesc('t.updated_at')->orderByDesc('t.id')->get()
            ->map(static function (object $row): array {
                $hasDraft = (bool) $row->has_draft;

                return [
                    'id' => (int) $row->id,
                    'revision' => (int) $row->draft_revision,
                    'updatedAt' => $row->updated_at,
                    'version' => $row->version === null ? null : (int) $row->version,
                    'hasDraft' => $hasDraft,
                    'name' => [
                        'en' => $hasDraft ? $row->draft_en : $row->published_en,
                        'fr' => $hasDraft ? $row->draft_fr : $row->published_fr,
                    ],
                ];
            })->all();

        $selected = null;
        if ($templateId !== null) {
            $template = ReviewTemplate::query()->where('organization_id', $organizationId)->whereKey($templateId)->firstOrFail();
            $versions = ReviewTemplateVersion::query()->where('organization_id', $organizationId)->where('template_id', $templateId)->orderByDesc('version');
            $history = (clone $versions)->get(['id', 'version', 'published_at']);
            $hasDraft = $template->draft_definition !== null;
            $version = $versionId === null
                ? ($hasDraft ? null : $versions->first())
                : $versions->whereKey($versionId)->firstOrFail();
            $selected = [
                'id' => $template->id,
                'revision' => $template->draft_revision,
                'hasDraft' => $hasDraft,
                'readOnly' => $version !== null,
                'version' => $version?->version,
                'versionId' => $version?->id,
                'definition' => $version !== null ? $version->definition : $template->draft_definition,
                'history' => $history->map(static fn (ReviewTemplateVersion $item): array => [
                    'id' => $item->id, 'version' => $item->version, 'publishedAt' => $item->getAttribute('published_at'),
                ])->all(),
            ];
        }

        return ['templates' => $templates, 'selected' => $selected];
    }
}
