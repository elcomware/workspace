<?php

namespace Modules\Learning\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\CurriculumNode;
use Modules\Learning\Services\CurriculumAuthority;

final readonly class CreateCurriculumNode
{
    public function __construct(private CurriculumAuthority $authority, private AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, ?int $parentId, string $kind, string $sourceLocale): CurriculumNode
    {
        return DB::transaction(function () use ($organization, $actor, $parentId, $kind, $sourceLocale): CurriculumNode {
            $actor = $this->authority->lock($organization, $actor);
            $locale = $this->authority->locale($sourceLocale);
            $parent = $parentId === null ? null : $this->authority->node($organization, $parentId);
            $allowed = match ($parent?->kind) {
                null => ['programme', 'course'],
                'programme' => ['course'],
                'course' => ['module'],
                'module' => ['unit'],
                'unit' => ['lesson'],
                default => [],
            };

            if (! in_array($kind, $allowed, true)) {
                $this->authority->invalid('kind', 'This item cannot be added at that level.');
            }

            if ($parent !== null) {
                $root = $parent;
                for ($depth = 0; $depth < 4 && $root->parent_id !== null; $depth++) {
                    $root = $this->authority->node($organization, $root->parent_id);
                }
                $count = DB::selectOne(
                    'WITH RECURSIVE subtree(id) AS (SELECT id FROM learning_curriculum_nodes WHERE organization_id = ? AND id = ? UNION ALL SELECT n.id FROM learning_curriculum_nodes n JOIN subtree s ON n.parent_id = s.id WHERE n.organization_id = ?) SELECT COUNT(*) AS total FROM subtree',
                    [$organization->id, $root->id, $organization->id],
                );
                if ((int) ($count->total ?? 0) >= CurriculumAuthority::MAX_NODES) {
                    $this->authority->invalid('parent', 'This release exceeds the curriculum item limit.');
                }
            }

            $siblings = CurriculumNode::query()->where('organization_id', $organization->id)->where('parent_id', $parentId);
            if ($siblings->count() >= CurriculumAuthority::MAX_NODES) {
                $this->authority->invalid('parent', 'This level has reached its item limit.');
            }

            $node = CurriculumNode::query()->create([
                'organization_id' => $organization->id,
                'parent_id' => $parentId,
                'kind' => $kind,
                'source_locale' => $locale,
                'position' => (int) $siblings->max('position') + 1,
            ]);
            $this->audit->record($organization, $actor, 'learning.node_created', 'learning_curriculum_node', $node->id, ['kind' => $kind]);

            return $node;
        });
    }
}
