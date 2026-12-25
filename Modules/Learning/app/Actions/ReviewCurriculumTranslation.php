<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\CurriculumTranslation;
use Modules\Learning\Services\CurriculumAuthority;

final readonly class ReviewCurriculumTranslation
{
    public function __construct(private CurriculumAuthority $authority, private AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, int $nodeId, string $locale, int $expectedRevision): CurriculumTranslation
    {
        return DB::transaction(function () use ($organization, $actor, $nodeId, $locale, $expectedRevision): CurriculumTranslation {
            $actor = $this->authority->lock($organization, $actor);
            $node = $this->authority->node($organization, $nodeId);
            $locale = $this->authority->locale($locale);
            $query = CurriculumTranslation::query()->where('organization_id', $organization->id)->where('node_id', $nodeId);
            $row = (clone $query)->where('locale', $locale)->first();
            $source = (clone $query)->where('locale', $node->source_locale)->first();

            if ($row === null || $source === null || $row->revision !== $expectedRevision || $row->source_revision !== $source->revision || $row->state === 'needs_review') {
                $this->authority->invalid('revision', 'Save the translation against the current source before review.');
            }
            if ($row->state !== 'reviewed') {
                $row->update(['state' => 'reviewed']);
                $this->audit->record($organization, $actor, 'learning.translation_reviewed', 'learning_curriculum_node', $nodeId, ['locale' => $locale, 'revision' => $row->revision]);
            }

            return $row;
        });
    }
}
