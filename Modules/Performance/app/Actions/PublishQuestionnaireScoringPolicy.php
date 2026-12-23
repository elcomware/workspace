<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\QuestionnaireModerationSnapshot;
use Modules\Performance\Models\QuestionnaireScoringPolicy;
use Modules\Performance\Models\ReviewCycle;
use Modules\Performance\Models\ReviewTemplateVersion;
use Modules\Performance\Support\ReviewTemplateAuthorizer;

/** Internal policy publication only. Never calculates, releases or changes a result. */
final class PublishQuestionnaireScoringPolicy
{
    public function __construct(private readonly ReviewTemplateAuthorizer $authorizer, private readonly AuditTrail $audit) {}

    /**
     * @param  array<array-key,mixed>  $bands  Ordered inclusive performance lower bounds.
     * @param  array<array-key,mixed>  $thresholds  Optional medium/high thresholds by assessed axis.
     */
    public function handle(Organization $org, Membership $actor, int $cycleId, int $templateVersionId, ?int $previousId, array $bands, array $thresholds, string $reason): QuestionnaireScoringPolicy
    {
        $this->authorizer->manager($org, $actor);
        if (! mb_check_encoding($reason, 'UTF-8') || str_contains($reason, chr(0))) {
            $this->invalid('reason', 'Enter a reason of up to 500 characters.');
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            $this->invalid('reason', 'Enter a reason of up to 500 characters.');
        }
        $definition = $this->definition($bands, $thresholds);

        return DB::transaction(function () use ($org, $actor, $cycleId, $templateVersionId, $previousId, $definition, $reason): QuestionnaireScoringPolicy {
            Membership::query()->where('organization_id', $org->id)->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            ReviewCycle::query()->where('organization_id', $org->id)->where('workflow', 'questionnaire')->whereKey($cycleId)->lockForUpdate()->firstOrFail();
            $manager = $this->authorizer->manager($org, $actor);
            // Cycle lock serializes this check with every first moderation.
            // Never mix different grade bands within the same cohort.
            if (QuestionnaireModerationSnapshot::query()->where('organization_id', $org->id)
                ->where('cycle_id', $cycleId)->where('template_version_id', $templateVersionId)->exists()) {
                $this->invalid('gradeBands', 'Scoring policy is locked after moderation begins.');
            }
            $template = ReviewTemplateVersion::query()->where('organization_id', $org->id)->whereKey($templateVersionId)->firstOrFail();
            $assessed = [];
            foreach ($template->definition['reviewers'] as $reviewer) {
                foreach (['performance', 'development'] as $axis) {
                    if (! BigDecimal::of($reviewer[$axis])->isZero()) {
                        $assessed[$axis] = true;
                    }
                }
            }
            if (isset($assessed['performance']) !== ($definition['gradeBands'] !== [])) {
                $this->invalid('gradeBands', 'Set grade bands only when performance is assessed.');
            }
            if (array_diff_key($definition['axisThresholds'], $assessed) !== []) {
                $this->invalid('axisThresholds', 'Choose thresholds only for assessed axes.');
            }

            $latest = QuestionnaireScoringPolicy::query()->where('organization_id', $org->id)
                ->where('cycle_id', $cycleId)->where('template_version_id', $templateVersionId)->orderByDesc('version')->first();
            if ($latest?->id !== $previousId) {
                $this->invalid('previousId', 'The scoring policy changed. Refresh before publishing.');
            }

            $policy = QuestionnaireScoringPolicy::query()->create([
                'organization_id' => $org->id, 'cycle_id' => $cycleId, 'template_version_id' => $templateVersionId,
                'predecessor_id' => $previousId, 'published_by' => $manager->id, 'version' => ($latest->version ?? 0) + 1,
                'definition' => $definition, 'reason' => $reason, 'published_at' => now(),
            ]);
            $this->audit->record($org, $manager, 'performance.questionnaire.scoring_policy_published', 'questionnaire_scoring_policy', $policy->id, [
                'cycle_id' => $cycleId, 'template_version_id' => $templateVersionId, 'version' => $policy->version, 'predecessor_id' => $previousId,
            ]);

            return $policy;
        }, 3);
    }

    /**
     * @param  array<array-key,mixed>  $bands
     * @param  array<array-key,mixed>  $thresholds
     * @return array{schemaVersion:1,gradeBands:list<array{key:string,minimum:string}>,axisThresholds:array<string,array{middle:string,high:string}>}
     */
    private function definition(array $bands, array $thresholds): array
    {
        if (! array_is_list($bands) || ($bands !== [] && count($bands) < 2) || count($bands) > 20) {
            $this->invalid('gradeBands', 'Choose between two and twenty ordered grade bands beginning at zero.');
        }
        $gradeBands = [];
        $seen = [];
        $last = null;
        foreach ($bands as $band) {
            if (! is_array($band) || count($band) !== 2 || ! is_string($band['key'] ?? null)
                || preg_match('/\A[A-Za-z][A-Za-z0-9_-]{0,31}\z/', $band['key']) !== 1 || isset($seen[strtolower($band['key'])])) {
                $this->invalid('gradeBands', 'Choose distinct grade keys.');
            }
            $minimum = $this->decimal($band['minimum'] ?? null, 'gradeBands');
            if (($last === null && ! $minimum->isZero()) || ($last !== null && ! $minimum->isGreaterThan($last))) {
                $this->invalid('gradeBands', 'Choose between two and twenty ordered grade bands beginning at zero.');
            }
            $seen[strtolower($band['key'])] = true;
            $last = $minimum;
            $gradeBands[] = ['key' => $band['key'], 'minimum' => (string) $minimum];
        }
        if (array_diff(array_keys($thresholds), ['performance', 'development']) !== []) {
            $this->invalid('axisThresholds', 'Choose thresholds only for assessed axes.');
        }
        $axisThresholds = [];
        foreach (['performance', 'development'] as $axis) {
            if (! array_key_exists($axis, $thresholds)) {
                continue;
            }
            $pair = $thresholds[$axis];
            if (! is_array($pair) || count($pair) !== 2) {
                $this->invalid('axisThresholds', 'Set both ordered thresholds for each included axis.');
            }
            $middle = $this->decimal($pair['middle'] ?? null, 'axisThresholds');
            $high = $this->decimal($pair['high'] ?? null, 'axisThresholds');
            if ($middle->isZero() || ! $high->isGreaterThan($middle)) {
                $this->invalid('axisThresholds', 'Set both ordered thresholds for each included axis.');
            }
            $axisThresholds[$axis] = ['middle' => (string) $middle, 'high' => (string) $high];
        }

        if ($gradeBands === [] && $axisThresholds === []) {
            $this->invalid('gradeBands', 'Set grade bands or axis thresholds.');
        }

        return ['schemaVersion' => 1, 'gradeBands' => $gradeBands, 'axisThresholds' => $axisThresholds];
    }

    private function decimal(mixed $value, string $field): BigDecimal
    {
        if (! is_string($value) || preg_match('/\A(?:0|[1-9][0-9]?|100)(?:\.[0-9]{1,6})?\z/', $value) !== 1
            || BigDecimal::of($value)->isGreaterThan(100)) {
            $this->invalid($field, 'Choose a threshold from zero to 100 with up to six decimal places.');
        }

        return BigDecimal::of($value)->toScale(6);
    }

    private function invalid(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => __($message)]);
    }
}
