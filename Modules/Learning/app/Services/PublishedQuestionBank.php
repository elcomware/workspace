<?php

namespace Modules\Learning\Services;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningAssessmentVersion;

/** Reuse reviewed question snapshots; the new assessment owns its edited copy. */
final class PublishedQuestionBank
{
    /** @return array<string,mixed> */
    public function browse(Organization $organization, ?int $version, string $search, int $page): array
    {
        if ($version !== null) {
            $source = LearningAssessmentVersion::query()->where('organization_id', $organization->id)->whereKey($version)->firstOrFail();
            $questions = [];
            foreach ($source->definition['sections'] as $section) {
                foreach ($section['questions'] as $question) {
                    $questions[] = $question;
                }
            }

            return ['version' => $source->id, 'questions' => $questions];
        }

        $query = DB::table('learning_assessment_versions as v')->join('learning_assessments as a', fn ($join) => $join->on('v.organization_id', 'a.organization_id')->on('v.assessment_id', 'a.id'))
            ->where('v.organization_id', $organization->id)->where('a.state', 'published');
        if ($search !== '') {
            $query->whereRaw('LOWER(a.title) LIKE ?', ['%'.mb_strtolower($search).'%']);
        }
        $list = $query->orderByDesc('v.id')->paginate(12, ['v.id', 'a.title', 'a.kind', 'v.revision'], 'page', $page);

        return ['sources' => $list->items(), 'page' => $list->currentPage(), 'lastPage' => $list->lastPage(), 'total' => $list->total()];
    }
}
