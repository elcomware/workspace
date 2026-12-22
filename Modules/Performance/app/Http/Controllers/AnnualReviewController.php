<?php

namespace Modules\Performance\Http\Controllers;

use App\Contracts\People\StaffDirectory;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Modules\Performance\Actions\AcknowledgeReviewResult;
use Modules\Performance\Actions\AttachReviewEvidence;
use Modules\Performance\Actions\OpenAnnualReview;
use Modules\Performance\Actions\ReleaseReviewResult;
use Modules\Performance\Actions\SubmitReviewAssessment;
use Modules\Performance\Models\Appraisal;
use Modules\Performance\Models\GoalEvidence;
use Modules\Performance\Services\PerformanceDashboardData;
use Modules\Performance\Support\ReviewFlow;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Annual reviews: People staff (performance.manage) open reviews, may record
 * feedback on a reviewer's behalf and release results; each participant
 * gives feedback at their own step and the employee acknowledges the result.
 */
final class AnnualReviewController
{
    public function __construct(
        private readonly PerformanceDashboardData $data,
        private readonly StaffDirectory $staff,
    ) {}

    public function store(Request $request, Organization $organization, OpenAnnualReview $action): RedirectResponse
    {
        $actor = $this->actor($request);
        abort_unless($this->data->canManage($actor), 403);
        $valid = $request->validate([
            'employee_id' => ['required', 'integer'],
            'manager_id' => ['required', 'integer'],
            'peer_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'year' => ['required', 'integer', 'between:1900,2200'],
            'deadline' => ['required', 'date'],
            'weights' => ['required', 'array', 'size:3'],
            'weights.*' => ['required', 'integer', 'between:1,98'],
            'labels' => ['required', 'array', 'size:5'],
            'labels.*' => ['required', 'string', 'max:100'],
            'objectives' => ['required', 'array', 'between:1,12'],
            'objectives.*.indicator_id' => ['nullable', 'integer'],
            'objectives.*.title' => ['required', 'string', 'max:200'],
            'objectives.*.result' => ['required', 'string', 'max:1600'],
            'objectives.*.weight' => ['required', 'integer', 'between:1,100'],
        ]);

        $appraisal = $action->handle($organization, $actor, [
            'employee_id' => (int) $valid['employee_id'],
            'manager_id' => (int) $valid['manager_id'],
            'peer_id' => (int) $valid['peer_id'],
            'name' => (string) $valid['name'],
            'year' => (int) $valid['year'],
            'deadline' => (string) $valid['deadline'],
            'weights' => array_values(array_map('intval', $valid['weights'])),
            'labels' => array_values(array_map('strval', $valid['labels'])),
            'objectives' => array_values(array_map(static fn (array $o): array => [
                'indicator_id' => isset($o['indicator_id']) ? (int) $o['indicator_id'] : null,
                'title' => (string) $o['title'],
                'result' => (string) $o['result'],
                'weight' => (int) $o['weight'],
            ], $valid['objectives'])),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Annual review opened')]);

        return to_route('performance.index', ['organization' => $organization->slug, 'open' => $appraisal->id]);
    }

    public function evidence(Request $request, Organization $organization, Appraisal $appraisal, AttachReviewEvidence $action): RedirectResponse
    {
        [$actor, $role, $manage] = $this->participant($request, $organization, $appraisal);
        abort_unless($manage || $role !== '', 403);
        $valid = $request->validate([
            'objective' => ['required', 'integer'],
            'note' => ['required', 'string', 'max:1500'],
            'reference' => ['nullable', 'string', 'max:400'],
            'attachment' => ['nullable', 'file', 'max:72', 'mimes:pdf,png,jpg,jpeg,txt'],
        ]);

        $action->handle($organization, $actor, $appraisal, [
            'goal_id' => (int) $valid['objective'],
            'note' => (string) $valid['note'],
            'reference' => isset($valid['reference']) ? (string) $valid['reference'] : null,
            'shared' => $role === 'Peer' || $request->boolean('shared'),
        ], $request->file('attachment'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Evidence attached')]);

        return back();
    }

    public function download(Request $request, Organization $organization, Appraisal $appraisal, GoalEvidence $evidence): StreamedResponse
    {
        [, $role, $manage] = $this->participant($request, $organization, $appraisal);
        abort_unless($manage || $role !== '', 403);
        abort_unless($evidence->organization_id === $organization->id && $appraisal->goals()->whereKey($evidence->goal_id)->exists(), 404);
        abort_if(! $manage && $role === 'Peer' && ! $evidence->shared, 403);
        abort_if($evidence->attachment_path === null || ! Storage::disk('local')->exists($evidence->attachment_path), 404);

        return Storage::disk('local')->download($evidence->attachment_path, $evidence->attachment_name ?? 'evidence');
    }

    public function assess(Request $request, Organization $organization, Appraisal $appraisal, SubmitReviewAssessment $action): RedirectResponse
    {
        [$actor, $role, $manage] = $this->participant($request, $organization, $appraisal);
        abort_unless($manage || ($role !== '' && $role === $appraisal->phase), 403);
        $valid = $request->validate([
            'answers' => ['required', 'array'],
            'answers.*.score' => ['required', 'integer', 'between:1,5'],
            'answers.*.note' => ['required', 'string', 'max:1600'],
        ]);

        $answers = [];
        foreach ($valid['answers'] as $goalId => $answer) {
            $answers[(int) $goalId] = ['score' => (int) $answer['score'], 'note' => (string) $answer['note']];
        }
        $action->handle($organization, $actor, $appraisal, $answers);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Feedback recorded')]);

        return back();
    }

    public function release(Request $request, Organization $organization, Appraisal $appraisal, ReleaseReviewResult $action): RedirectResponse
    {
        [$actor, , $manage] = $this->participant($request, $organization, $appraisal);
        abort_unless($manage, 403);
        $valid = $request->validate([
            'level' => ['required', 'integer', 'between:1,5'],
            'reference' => ['required', 'string', 'max:400'],
            'reason' => ['required', 'string', 'max:1600'],
            'bonus' => ['required', 'numeric', 'between:0,1000000000000'],
            'leave' => ['required', 'numeric', 'between:0,366'],
            'next' => ['required', 'string', 'max:2000'],
            'message' => ['required', 'string', 'max:1800'],
        ]);

        $action->handle($organization, $actor, $appraisal, [
            'level' => (int) $valid['level'],
            'reason' => (string) $valid['reason'],
            'reference' => (string) $valid['reference'],
            'bonus' => (float) $valid['bonus'],
            'leave' => (float) $valid['leave'],
            'next' => (string) $valid['next'],
            'message' => (string) $valid['message'],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Result released to the employee')]);

        return back();
    }

    public function acknowledge(Request $request, Organization $organization, Appraisal $appraisal, AcknowledgeReviewResult $action): RedirectResponse
    {
        [$actor, $role, $manage] = $this->participant($request, $organization, $appraisal);
        abort_unless($manage || $role === 'Self', 403);
        $action->handle($organization, $actor, $appraisal);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Receipt recorded')]);

        return back();
    }

    private function actor(Request $request): Membership
    {
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');

        return $actor;
    }

    /** @return array{0: Membership, 1: string, 2: bool} actor, reviewer role, can manage */
    private function participant(Request $request, Organization $organization, Appraisal $appraisal): array
    {
        abort_unless($appraisal->organization_id === $organization->id, 404);
        $actor = $this->actor($request);
        $me = $this->staff->forMembership($organization->id, $actor->id)?->employeeId;

        return [$actor, ReviewFlow::roleOf($appraisal, $me), $this->data->canManage($actor)];
    }
}
