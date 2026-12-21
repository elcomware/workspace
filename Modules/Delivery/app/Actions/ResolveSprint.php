<?php

namespace Modules\Delivery\Actions;

use Illuminate\Support\Carbon;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Models\Sprint;

/** Finds a project's sprint by name, creating it (two weeks from today) when new. */
final class ResolveSprint
{
    public function handle(Project $project, string $name): ?Sprint
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }

        $sprints = Sprint::query()->where('organization_id', $project->organization_id)->where('project_id', $project->id)->get();
        foreach ($sprints as $sprint) {
            if (strcasecmp(self::nameOf($sprint), $name) === 0) {
                return $sprint;
            }
        }

        $number = ((int) $sprints->max('number')) + 1;
        if (preg_match('/^sprint\s+(\d+)$/i', $name, $match) === 1 && ! $sprints->contains('number', (int) $match[1])) {
            $number = (int) $match[1];
        }

        return Sprint::create([
            'organization_id' => $project->organization_id,
            'project_id' => $project->id,
            'number' => $number,
            'name' => $name,
            'goal' => '',
            'starts' => Carbon::today()->toDateString(),
            'ends' => Carbon::today()->addDays(13)->toDateString(),
            'status' => 'planned',
        ]);
    }

    public static function nameOf(Sprint $sprint): string
    {
        return $sprint->name !== null && $sprint->name !== '' ? $sprint->name : 'Sprint '.$sprint->number;
    }
}
