<?php

namespace Modules\Publishing\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\Question;
use Modules\Publishing\Models\Questionnaire;

final class AttachQuestionnaire
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function createQuestionnaire(Organization $organization, Membership $actor, PageVersion $version, string $title): Questionnaire
    {
        if ($version->organization_id !== $organization->id) {
            abort(404);
        }

        $questionnaire = Questionnaire::create([
            'organization_id' => $organization->id,
            'version_id' => $version->id,
            'title' => trim($title),
        ]);

        $this->audit->record($organization, $actor, 'questionnaire.created', 'questionnaire', $questionnaire->id, [
            'version_id' => $version->id,
            'title' => $questionnaire->title,
        ]);

        return $questionnaire;
    }

    /**
     * @param array{
     *   prompt: string,
     *   kind: string,
     *   choices?: array<int, string>|null,
     *   required: bool
     * } $data
     */
    public function addQuestion(Organization $organization, Membership $actor, Questionnaire $questionnaire, array $data): Question
    {
        if ($questionnaire->organization_id !== $organization->id) {
            abort(404);
        }

        $maxPos = Question::query()
            ->where('organization_id', $organization->id)
            ->where('questionnaire_id', $questionnaire->id)
            ->max('position');

        $position = is_numeric($maxPos) ? ((int) $maxPos) + 1 : 0;

        $question = Question::create([
            'organization_id' => $organization->id,
            'questionnaire_id' => $questionnaire->id,
            'prompt' => trim($data['prompt']),
            'kind' => trim($data['kind']),
            'choices' => $data['choices'] ?? null,
            'position' => $position,
            'required' => $data['required'],
        ]);

        $this->audit->record($organization, $actor, 'question.created', 'question', $question->id, [
            'questionnaire_id' => $questionnaire->id,
        ]);

        return $question;
    }
}
