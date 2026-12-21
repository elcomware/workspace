<?php

namespace Modules\Delivery\Services\Contracts;

use App\Contracts\Media\MediaSpaceDefinition;
use App\Contracts\Media\MediaSpaceProvider;
use Illuminate\Support\Str;
use Modules\Delivery\Models\Project;

final class DeliveryMediaSpaces implements MediaSpaceProvider
{
    /** @var list<string> */
    public const array PROJECT_FOLDERS = ['Briefs', 'Deliverables', 'Client uploads', 'Handover', 'Internal'];

    public function spacesFor(int $organizationId): array
    {
        $projects = Project::query()
            ->where('organization_id', $organizationId)
            ->orderBy('id')
            ->get(['id', 'code', 'name']);

        $spaces = [];
        foreach ($projects as $project) {
            $spaces[] = self::definitionFor($project);
        }

        return $spaces;
    }

    public static function definitionFor(Project $project): MediaSpaceDefinition
    {
        $slug = Str::slug($project->code) ?: 'p-'.$project->id;

        return new MediaSpaceDefinition(
            key: Str::limit('project-'.$slug, 48, ''),
            title: $project->name,
            module: 'delivery',
            classification: 'client',
            publicCapable: false,
            restrictedRoot: false,
            retentionDays: 1825,
            quotaBytes: 10_737_418_240,
            defaultFolders: self::PROJECT_FOLDERS,
            scopeType: 'project',
            scopeId: $project->id,
        );
    }
}
