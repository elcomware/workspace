<?php

namespace Modules\Performance\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Modules\Performance\Actions\PublishQuestionnaireScoringPolicy;
use Modules\Performance\Actions\RecordQuestionnaireModerationSnapshot;
use Modules\Performance\Models\QuestionnaireModerationSnapshot;
use Modules\Performance\Models\QuestionnaireResultPublication;
use Modules\Performance\Models\QuestionnaireScoringPolicy;
use Modules\Performance\Models\ReviewCycle;
use Modules\Performance\Models\ReviewTemplateVersion;
use Modules\Performance\Support\ReviewTemplateAuthorizer;
use Symfony\Component\HttpFoundation\Response;

final class QuestionnaireModerationController
{
    public function __construct(private readonly ReviewTemplateAuthorizer $authorizer) {}

    public function index(Request $request, Organization $organization): Response
    {
        $org = $organization;
        $this->manager($request, $org);
        $input = $request->query->all();
        foreach (['cycle', 'target', 'after'] as $field) {
            $value = $input[$field] ?? null;
            abort_unless(($value === null && $field !== 'cycle') || (is_string($value) && preg_match('/^[1-9][0-9]{0,17}$/D', $value) === 1), 422);
        }
        $cycle = ReviewCycle::query()->where('organization_id', $org->id)->where('workflow', 'questionnaire')->whereKey((int) $input['cycle'])->firstOrFail();
        $query = DB::table('review_questionnaire_targets as t')
            ->leftJoin('employees as e', fn ($j) => $j->on('e.organization_id', 't.organization_id')->on('e.id', 't.employee_id'))
            ->leftJoin('teams as team', fn ($j) => $j->on('team.organization_id', 't.organization_id')->on('team.id', 't.team_id'))
            ->leftJoin('units as u', fn ($j) => $j->on('u.organization_id', 't.organization_id')->on('u.id', 't.unit_id'))
            ->join('review_questionnaire_launches as l', fn ($j) => $j->on('l.organization_id', 't.organization_id')->on('l.id', 't.launch_id')->on('l.cycle_id', 't.cycle_id'))
            ->where('t.organization_id', $org->id)->where('t.cycle_id', $cycle->id);
        $columns = ['t.id', 't.subject_kind', 'e.legal_name as employee', 'team.name as team', 'u.name as unit', 'l.template_version_id'];
        $rows = (clone $query)->where('t.id', '>', (int) ($input['after'] ?? 0))->orderBy('t.id')->limit(26)->get($columns);
        $subject = static fn (\stdClass $r): string => (string) ($r->employee ?? $r->team ?? $r->unit ?? $org->name);
        $page = $rows->take(25);
        $items = $page->map(fn ($row) => ['id' => (int) $row->id, 'label' => $subject($row), 'kind' => $row->subject_kind]);
        $target = isset($input['target']) ? (clone $query)->where('t.id', (int) $input['target'])->first($columns) : null;
        abort_if(isset($input['target']) && $target === null, 404);
        $detail = $target === null ? null : $this->detail($org, $cycle->id, $target, $subject($target));
        $this->manager($request, $org);

        $response = Inertia::render('performance/questionnaire-moderation', [
            'organization' => ['slug' => $org->slug], 'cycle' => ['id' => $cycle->id, 'name' => $cycle->name],
            'targets' => $items, 'after' => isset($input['after']) ? (int) $input['after'] : null, 'next' => $rows->count() > 25 ? (int) $page->last()->id : null, 'detail' => $detail,
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function policy(Request $request, Organization $organization, PublishQuestionnaireScoringPolicy $publish): JsonResponse
    {
        $org = $organization;
        $actor = $this->manager($request, $org);
        $this->jsonBody($request);
        $x = $request->validate([
            'cycle' => ['required', 'integer', 'min:1'], 'template' => ['required', 'integer', 'min:1'],
            'previous' => ['nullable', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:500'],
            'bands' => ['present', 'array', 'list', 'max:20'], 'bands.*' => ['required', 'array:key,minimum'],
            'thresholds' => ['present', 'array:performance,development'], 'thresholds.*' => ['required', 'array:middle,high'],
        ]);
        // Use this desk only for an actual launched cycle/template pair.
        abort_unless(DB::table('review_questionnaire_launches')->where('organization_id', $org->id)
            ->where('cycle_id', (int) $x['cycle'])->where('template_version_id', (int) $x['template'])->exists(), 404);
        $saved = $publish->handle($org, $actor, (int) $x['cycle'], (int) $x['template'], isset($x['previous']) ? (int) $x['previous'] : null, $x['bands'], $x['thresholds'], $x['reason']);

        return response()->json(['id' => $saved->id], 201, ['Cache-Control' => 'private, no-store']);
    }

    public function record(Request $request, Organization $organization, RecordQuestionnaireModerationSnapshot $record): JsonResponse
    {
        $org = $organization;
        $actor = $this->manager($request, $org);
        $this->jsonBody($request);
        $x = $request->validate([
            'target' => ['required', 'integer', 'min:1'], 'policy' => ['required', 'integer', 'min:1'],
            'previous' => ['nullable', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:500'],
            'submissions' => ['required', 'array:self,manager,peer'], 'submissions.*' => ['required', 'integer', 'min:1'],
            'rubrics' => ['present', 'array:self,manager,peer'], 'rubrics.*' => ['array', 'max:1500'], 'rubrics.*.*' => ['required', 'string', 'max:64'],
        ]);
        $saved = $record->handle($org, $actor, (int) $x['target'], (int) $x['policy'], isset($x['previous']) ? (int) $x['previous'] : null, array_map('intval', $x['submissions']), $x['rubrics'], $x['reason']);

        return response()->json(['id' => $saved->id], 201, ['Cache-Control' => 'private, no-store']);
    }

    /** @return array<string,mixed> */
    private function detail(Organization $org, int $cycle, \stdClass $target, string $label): array
    {
        $version = ReviewTemplateVersion::query()->where('organization_id', $org->id)->whereKey((int) $target->template_version_id)->firstOrFail();
        $questionRows = [];
        foreach ($version->definition['sections'] as $section) {
            foreach ($section['questions'] as $question) {
                $questionRows[$question['key']] = $question;
            }
        }
        $seats = DB::table('review_questionnaire_assignments as a')
            ->leftJoin('review_questionnaire_submissions as s', fn ($j) => $j->on('s.organization_id', 'a.organization_id')->on('s.assignment_id', 'a.id')->on('s.submitted_by', 'a.reviewer_membership_id'))
            ->where('a.organization_id', $org->id)->where('a.target_id', $target->id)->orderBy('a.id')->get(['a.role', 's.id as submission', 's.answers']);
        $reviews = [];
        foreach ($seats as $seat) {
            $evidence = [];
            $answers = $seat->answers === null ? [] : json_decode((string) $seat->answers, true, 512, JSON_THROW_ON_ERROR);
            foreach ($answers as $answer) {
                $question = $questionRows[$answer['question_key']] ?? null;
                if ($question === null) {
                    continue;
                }
                $na = ($answer['not_applicable'] ?? false) === true;
                $evidence[] = [
                    'key' => $question['key'], 'label' => $question['label'], 'na' => $na,
                    'value' => $na ? (string) ($answer['reason'] ?? '') : $this->answerText($question, $answer['value'] ?? null),
                    'rubric' => ! $na && $question['scoring'] === 'rubric'
                        ? array_map(static fn (array $r): array => ['key' => $r['key'], 'label' => $r['label']], $question['rubric']) : [],
                ];
            }
            $reviews[] = ['role' => (string) $seat->role, 'submission' => $seat->submission === null ? null : (int) $seat->submission, 'evidence' => $evidence];
        }

        $policy = QuestionnaireScoringPolicy::query()->where('organization_id', $org->id)->where('cycle_id', $cycle)
            ->where('template_version_id', $version->id)->orderByDesc('version')->first();
        $snapshots = QuestionnaireModerationSnapshot::query()->where('organization_id', $org->id)->where('cycle_id', $cycle)->where('target_id', $target->id);
        $latest = $snapshots->orderByDesc('version')->first();
        $publication = QuestionnaireResultPublication::query()->where('organization_id', $org->id)->where('target_id', $target->id)->orderByDesc('version')->first(['id', 'version', 'moderation_snapshot_id']);
        $frozen = QuestionnaireModerationSnapshot::query()->where('organization_id', $org->id)->where('cycle_id', $cycle)->where('template_version_id', $version->id)->exists();
        $axes = [];
        foreach ($version->definition['reviewers'] as $reviewer) {
            foreach (['performance', 'development'] as $axis) {
                if (! BigDecimal::of($reviewer[$axis])->isZero()) {
                    $axes[$axis] = true;
                }
            }
        }

        return [
            'id' => (int) $target->id, 'label' => $label, 'template' => $version->id, 'axes' => array_keys($axes),
            'reviews' => $reviews, 'frozen' => $frozen,
            'publication' => $publication === null ? null : ['id' => $publication->id, 'version' => $publication->version, 'moderation' => $publication->moderation_snapshot_id],
            'policy' => $policy === null ? null : ['id' => $policy->id, 'version' => $policy->version, 'definition' => ['gradeBands' => $policy->definition['gradeBands'], 'axisThresholds' => $policy->definition['axisThresholds']]],
            // Do not expose evidence digest, reviewer identity, moderator reason, or raw snapshot anywhere.
            'draft' => $latest === null ? null : [
                'id' => $latest->id, 'version' => $latest->version, 'policy' => $latest->policy_id,
                'axes' => $latest->scoring['result']['axes'], 'grade' => $latest->scoring['grade'], 'rubrics' => $latest->scoring['rubrics'],
            ],
        ];
    }

    /** @param array<string,mixed> $question
     * @return string|list<array{en?:string,fr?:string}>
     */
    private function answerText(array $question, mixed $value): string|array
    {
        if ($question['type'] === 'single_choice' || $question['type'] === 'multiple_choice') {
            $labels = array_column($question['options'], 'label', 'key');

            return array_values(array_intersect_key($labels, array_fill_keys((array) $value, true)));
        }

        return $question['type'] === 'rich_text' ? $this->plain($value) : (is_string($value) ? $value : '');
    }

    private function plain(mixed $node): string
    {
        if (! is_array($node)) {
            return '';
        }
        if (is_string($node['text'] ?? null)) {
            return $node['text'];
        }
        if (($node['type'] ?? null) === 'hardBreak') {
            return "\n";
        }
        $content = array_map($this->plain(...), (array) ($node['content'] ?? []));
        if (($node['type'] ?? null) === 'bulletList') {
            return implode("\n", array_map(static fn (string $text): string => '• '.$text, $content));
        }
        if (($node['type'] ?? null) === 'orderedList') {
            return implode("\n", array_map(static fn (int $index, string $text): string => ($index + 1).'. '.$text, array_keys($content), $content));
        }

        return implode(in_array($node['type'] ?? '', ['doc', 'listItem'], true) ? "\n" : '', $content);
    }

    private function manager(Request $request, Organization $org): Membership
    {
        $member = $request->attributes->get('active_membership');
        abort_unless($member instanceof Membership, 403);

        return $this->authorizer->manager($org, $member);
    }

    private function jsonBody(Request $request): void
    {
        abort_unless($request->expectsJson() && $request->isJson(), 406);
        abort_if(strlen($request->getContent()) > 65536, 413);
    }
}
