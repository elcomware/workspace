<?php

namespace Modules\Delivery\Services\Contracts;

use App\Contracts\Delivery\ProjectBrief;
use App\Contracts\Delivery\ProjectIntake;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Delivery\Actions\CreateProject;
use Modules\Delivery\Actions\CreateTask;
use Modules\Delivery\Actions\ResolveSprint;
use Modules\Delivery\Actions\UpdateTask;
use Modules\Delivery\Models\Project;

final class DeliveryProjectIntake implements ProjectIntake
{
    public function __construct(private readonly CreateProject $create, private readonly CreateTask $tasks, private readonly ResolveSprint $sprints) {}

    public function byContract(int $organizationId): array
    {
        $ids = [];
        foreach (Project::query()->where('organization_id', $organizationId)->whereNotNull('contract_id')->orderBy('id')->get(['id', 'contract_id']) as $project) {
            if ($project->contract_id !== null) {
                $ids[$project->contract_id] ??= $project->id;
            }
        }

        return $ids;
    }

    // Called inside the proposal transaction while the proposal row is locked.
    public function start(ProjectBrief $brief): int
    {
        $org = Organization::query()->findOrFail($brief->organizationId);
        $actor = Membership::query()->where('organization_id', $org->id)->findOrFail($brief->actorId);
        [$first,$goal] = match ($brief->stage) {
            'Develop' => ['Review the existing brief and design files', 'Agree what to build, what to reuse and how the team will test the result.'],
            'Deploy' => ['Check site readiness and access', 'Confirm what is ready to install, who needs training and how to hand over the work.'],
            default => ['Confirm the audience and purpose', 'Agree who the organisation serves and how the identity should communicate its purpose.'],
        };
        $start = Carbon::parse($brief->start)->toImmutable();
        $project = $this->create->handle($org, $actor, [
            'account_id' => $brief->accountId, 'contract_id' => $brief->contractId, 'code' => 'CTR-'.$brief->contractId,
            'name' => Str::limit($brief->title, 180, ''), 'manager_id' => $brief->ownerId, 'status' => 'active', 'stage' => $brief->stage,
            'starts' => $brief->start, 'ends' => $start->addDays(42)->toDateString(), 'currency' => $brief->currency,
            'description' => implode("\n", array_filter([$brief->objective, 'Agreed scope', ...$brief->scope, $brief->notes])),
        ]);
        $sprint = $this->sprints->handle($project, 'Sprint 1') ?? throw new \LogicException('Missing first sprint');
        $sprint->forceFill(['status' => 'active', 'goal' => $goal, 'starts' => $brief->start, 'ends' => $start->addDays(13)])->save();
        $starters = [[$first, $brief->objective, 2], ['Document delivery constraints', 'Review available budget, working environment, accessibility and users with the client.', 4], ['Agree the delivery plan', implode(' · ', $brief->scope), 7]];
        foreach ($starters as $index => [$title,$description,$days]) {
            $task = $this->tasks->handle($org, $actor, $project, [
                'column_id' => UpdateTask::column($project, $index === 0 ? 'To do' : 'Backlog')->id,
                'phase_id' => null, 'title' => $title, 'description' => $description, 'assignee_id' => $brief->ownerId,
                'priority' => $index === 0 ? 4 : 3, 'points' => $index === 2 ? 3 : 2, 'starts' => null, 'ends' => $start->addDays($days)->toDateString(),
            ]);
            $task->forceFill(['sprint_id' => $sprint->id])->save();
        }

        return $project->id;
    }
}
