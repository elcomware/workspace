<?php

namespace Modules\Delivery\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Project;

final class ApproveCharter
{
    public function handle(Request $r, Organization $org, Membership $actor, Project $project): void
    {
        $scope = ['organization_id' => $org->id, 'project_id' => $project->id];
        $date = 'required|date_format:Y-m-d';
        $text = 'required|string|max:1200';
        $r->validate(['start' => $date, 'finish' => $date.'|after_or_equal:start', 'sponsor' => 'required|string|max:150', 'outcome' => $text, 'acceptance' => $text, 'budget' => 'required|numeric|between:0,1000000000000', 'rate' => 'required|numeric|between:1,10000000', 'hours' => 'required|numeric|between:0.25,48', 'daily' => 'required|numeric|between:1,500', 'review' => 'required|integer|between:0,100', 'quality' => 'required|numeric|between:1,100']);
        if (DB::table('project_charters')->where($scope)->exists()) {
            throw ValidationException::withMessages(['baseline' => 'The original baseline is locked.']);
        }
        $baseline = app(CreateBaseline::class)->handle($org, $actor, $project, ['budget' => $r->float('budget'), 'target_finish' => (string) $r->string('finish'), 'quality_target' => $r->float('quality')]);
        DB::table('project_charters')->insert($scope + ['baseline_id' => $baseline->id, 'starts' => $r->input('start'), 'hourly_rate' => $r->float('rate'), 'hours_per_point' => $r->float('hours'), 'daily_hours' => $r->float('daily'), 'review_percent' => $r->integer('review'), 'approved_by' => $actor->id, 'approved_at' => now()] + $r->only('sponsor', 'outcome', 'acceptance'));
        $project->forceFill(['starts' => $r->input('start'), 'ends' => $baseline->target_finish])->save();
    }
}
