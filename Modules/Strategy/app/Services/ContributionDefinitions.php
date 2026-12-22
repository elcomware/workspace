<?php

namespace Modules\Strategy\Services;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\ReviewScopeSnapshot;
use App\Contracts\People\ReviewStaffMember;
use App\Models\Membership;
use App\Models\Organization;
use Brick\Math\BigDecimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\ContributionDefinition;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicContribution;

/** Contribution proposals are never authoritative measurements or appraisal scores. */
final class ContributionDefinitions
{
    public function __construct(
        private readonly ContributionScope $scopes,
        private readonly AuditTrail $audit,
    ) {}

    /** @param array<string, mixed> $data */
    public function propose(Organization $organization, Membership $actor, array $data): StrategicContribution
    {
        [$member, $admin] = $this->scopes->actor($organization, $actor);
        if (array_diff(array_keys($data), ['objective_id', 'indicator_id', 'parent_id', 'scope', 'subject_id', 'relationship', 'definition']) !== []) {
            $this->invalid('Remove unsupported contribution fields.');
        }
        $valid = Validator::make($data, [
            'objective_id' => ['required', 'integer', 'min:1'], 'indicator_id' => ['nullable', 'integer', 'min:1'],
            'parent_id' => ['nullable', 'integer', 'min:1'], 'scope' => ['required', 'in:organization,unit,team,employee'],
            'subject_id' => ['required_unless:scope,organization', 'prohibited_if:scope,organization', 'nullable', 'integer', 'min:1'],
            'relationship' => ['required', 'in:supporting,candidate_result'], 'definition' => ['required', 'array'],
        ])->validate();
        $scope = (string) $valid['scope'];
        $subjectId = isset($valid['subject_id']) ? (int) $valid['subject_id'] : null;
        $objective = $this->objective($organization, (int) $valid['objective_id']);
        $indicator = $this->indicator($organization, $objective, isset($valid['indicator_id']) ? (int) $valid['indicator_id'] : null);
        $definition = $this->definition($objective, $indicator, (string) $valid['relationship'], $valid['definition']);
        $parent = isset($valid['parent_id']) ? StrategicContribution::query()->where('organization_id', $organization->id)->whereKey($valid['parent_id'])->firstOrFail() : null;

        $facts = $this->scopes->facts($organization->id, $definition['starts']);
        $today = now()->toDateString();
        $current = $definition['starts'] === $today ? $facts : $this->scopes->facts($organization->id, $today);
        $this->checkScope($objective, $indicator, $scope, $subjectId, $parent, $facts, (string) $valid['relationship']);
        $parentTeam = $parent?->scope === 'team' ? $parent->team_id : null;
        if (! $admin && ! $this->scopes->owns($current, $scope, $subjectId, $member->id) && ! $this->scopes->supervises($current, $scope, $subjectId, $member->id, $parentTeam)) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($organization, $member, $valid, $objective, $indicator, $parent, $scope, $subjectId, $definition): StrategicContribution {
            $parentVersion = $this->parentVersion($organization, $parent, $definition['starts'], $definition['ends']);
            $record = StrategicContribution::create([
                'organization_id' => $organization->id, 'objective_id' => $objective->id, 'indicator_id' => $indicator?->id,
                'parent_id' => $parent?->id, 'scope' => $scope, 'unit_id' => $scope === 'unit' ? $subjectId : null,
                'team_id' => $scope === 'team' ? $subjectId : null, 'employee_id' => $scope === 'employee' ? $subjectId : null,
                'relationship' => $valid['relationship'], 'assigned_by' => $member->id,
            ]);
            ContributionDefinition::create($definition + ['organization_id' => $organization->id, 'contribution_id' => $record->id, 'revision' => 1, 'parent_definition_id' => $parentVersion?->id, 'status' => 'draft', 'created_by' => $member->id]);
            $this->audit->record($organization, $member, 'strategy.contribution.proposed', 'strategic_contribution', $record->id, ['revision' => 1]);

            return $record;
        });
    }

    public function submit(Organization $organization, Membership $actor, int $id, int $revision): ContributionDefinition
    {
        [$member,$admin] = $this->scopes->actor($organization, $actor);

        return DB::transaction(function () use ($organization, $member, $admin, $id, $revision): ContributionDefinition {
            [$record,$definition] = $this->locked($organization, $member, $id, $revision);
            $current = $this->scopes->facts($organization->id, now()->toDateString());
            $owns = $this->scopes->owns($current, $record->scope, $record->subjectId(), $member->id);
            if ((! $admin && ! $owns) || ($record->scope === 'employee' && $definition->status === 'draft' && ! $owns && $definition->created_by !== $member->id)) {
                throw new AuthorizationException;
            }
            if ($definition->status !== 'draft') {
                $this->invalid('The contribution changed. Refresh before continuing.');
            }
            $this->checkActiveDefinition($organization, $record, $definition, $current);
            $definition->update(['status' => 'submitted', 'submitted_by' => $member->id, 'submitted_at' => now()]);
            $this->audit->record($organization, $member, 'strategy.contribution.submitted', 'strategic_contribution', $record->id, ['revision' => $revision]);

            return $definition;
        });
    }

    public function decide(Organization $organization, Membership $actor, int $id, int $revision, string $decision, string $reason): ContributionDefinition
    {
        [$member,$admin] = $this->scopes->actor($organization, $actor);
        if (! in_array($decision, ['validated', 'returned'], true) || ($decision === 'returned' && trim($reason) === '') || mb_strlen($reason) > 1500) {
            $this->invalid('Choose a decision and explain a return.');
        }

        return DB::transaction(function () use ($organization, $member, $admin, $id, $revision, $decision, $reason): ContributionDefinition {
            [$record,$definition] = $this->locked($organization, $member, $id, $revision);
            if ($definition->status !== 'submitted') {
                $this->invalid('The contribution changed. Refresh before continuing.');
            }
            $current = $this->scopes->facts($organization->id, now()->toDateString());
            $effectiveDate = $definition->starts->toDateString();
            $effective = $effectiveDate === now()->toDateString() ? $current : $this->scopes->facts($organization->id, $effectiveDate);
            $subjectMember = $record->employee_id === null ? null : ($effective['staff'][$record->employee_id]->membershipId ?? null);
            if ($definition->submitted_by === $member->id || $subjectMember === $member->id || $this->scopes->owns($current, $record->scope, $record->subjectId(), $member->id)) {
                throw new AuthorizationException;
            }
            $parent = $record->parent_id === null ? null : StrategicContribution::query()->where('organization_id', $organization->id)->whereKey($record->parent_id)->firstOrFail();
            if (! $admin && ! $this->scopes->supervises($current, $record->scope, $record->subjectId(), $member->id, $parent?->scope === 'team' ? $parent->team_id : null)) {
                throw new AuthorizationException;
            }
            if ($decision === 'validated') {
                $this->checkActiveDefinition($organization, $record, $definition, $current);
            }
            $definition->update(['status' => $decision, 'decided_by' => $member->id, 'decided_at' => now(), 'decision_reason' => trim($reason) === '' ? null : trim($reason)]);
            $this->audit->record($organization, $member, 'strategy.contribution.'.$decision, 'strategic_contribution', $record->id, ['revision' => $revision]);

            return $definition;
        });
    }

    /** @param array<string,mixed> $data */
    public function revise(Organization $organization, Membership $actor, int $id, int $revision, array $data): ContributionDefinition
    {
        [$member,$admin] = $this->scopes->actor($organization, $actor);

        return DB::transaction(function () use ($organization, $member, $admin, $id, $revision, $data): ContributionDefinition {
            [$record,$previous] = $this->locked($organization, $member, $id, $revision);
            if (! in_array($previous->status, ['draft', 'returned', 'validated'], true)) {
                $this->invalid('The contribution changed. Refresh before continuing.');
            }
            $objective = $this->objective($organization, $record->objective_id);
            $indicator = $this->indicator($organization, $objective, $record->indicator_id);
            $parent = $record->parent_id === null ? null : StrategicContribution::query()->where('organization_id', $organization->id)->whereKey($record->parent_id)->firstOrFail();
            $definition = $this->definition($objective, $indicator, $record->relationship, $data);
            $facts = $this->scopes->facts($organization->id, $definition['starts']);
            $this->checkScope($objective, $indicator, $record->scope, $record->subjectId(), $parent, $facts, $record->relationship);
            $current = $definition['starts'] === now()->toDateString() ? $facts : $this->scopes->facts($organization->id, now()->toDateString());
            $owns = $this->scopes->owns($current, $record->scope, $record->subjectId(), $member->id);
            if ((! $admin && ! $owns) || ($record->scope === 'employee' && $previous->status === 'draft' && ! $owns && $previous->created_by !== $member->id)) {
                throw new AuthorizationException;
            }
            $parentVersion = $this->parentVersion($organization, $parent, $definition['starts'], $definition['ends']);
            $next = ContributionDefinition::create($definition + ['organization_id' => $organization->id, 'contribution_id' => $record->id, 'revision' => $revision + 1, 'previous_id' => $previous->id, 'parent_definition_id' => $parentVersion?->id, 'status' => 'draft', 'created_by' => $member->id]);
            $this->audit->record($organization, $member, 'strategy.contribution.revised', 'strategic_contribution', $record->id, ['revision' => $next->revision]);

            return $next;
        });
    }

    private function objective(Organization $org, int $id): Objective
    {
        return Objective::query()->where('organization_id', $org->id)->whereNull('archived_at')->with('annualPlan.plan')->whereKey($id)->firstOrFail();
    }

    private function indicator(Organization $org, Objective $objective, ?int $id): ?Indicator
    {
        return $id === null ? null : Indicator::query()->where('organization_id', $org->id)->where('objective_id', $objective->id)->whereKey($id)->firstOrFail();
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     */
    private function definition(Objective $objective, ?Indicator $indicator, string $relationship, array $data): array
    {
        if (array_diff(array_keys($data), ['title', 'baseline', 'target', 'unit', 'direction', 'starts', 'ends', 'method', 'measurement_kind']) !== []) {
            $this->invalid('Remove unsupported contribution fields.');
        }
        $number = ['required', 'string', 'regex:/^-?(?:0|[1-9][0-9]{0,13})(?:\.[0-9]{1,6})?$/D'];
        $valid = Validator::make($data, [
            'title' => ['required', 'string', 'max:200'], 'baseline' => $number, 'target' => $number, 'unit' => ['required', 'string', 'max:48'],
            'direction' => ['required', 'in:increase,decrease,maintain'], 'starts' => ['required', 'date_format:Y-m-d'],
            'ends' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts'], 'method' => ['required', 'string', 'max:1500'], 'measurement_kind' => ['sometimes', 'in:scalar,ratio'],
        ])->validate();
        $valid['measurement_kind'] ??= 'scalar';
        if ($valid['measurement_kind'] === 'ratio' && ($valid['unit'] !== '%' || BigDecimal::of($valid['baseline'])->isNegative() || BigDecimal::of($valid['target'])->isNegative() || BigDecimal::of($valid['baseline'])->compareTo(100) > 0 || BigDecimal::of($valid['target'])->compareTo(100) > 0)) {
            $this->invalid('Use percentage targets from zero to 100 for a ratio.');
        }
        $annual = $objective->annualPlan;
        $plan = $annual->plan;
        if ($valid['starts'] < $annual->year.'-01-01' || $valid['ends'] > $annual->year.'-12-31' || $valid['starts'] < $plan->starts->toDateString() || $valid['ends'] > $plan->ends->toDateString() || $valid['ends'] > $objective->due_on->toDateString()) {
            $this->invalid('Keep the contribution within the strategic objective period.');
        }
        if ($relationship === 'candidate_result' && ($indicator === null || $valid['unit'] !== $indicator->unit || $valid['direction'] !== $indicator->direction)) {
            $this->invalid('A result contribution must match the strategic indicator unit and direction.');
        }

        return $valid + ['pillar' => $objective->pillar, 'source_definition' => $indicator === null ? null : [
            'indicator_id' => $indicator->id, 'unit' => $indicator->unit, 'baseline' => $indicator->baseline, 'target' => $indicator->target, 'direction' => $indicator->direction,
        ]];
    }

    /** @param array{structure:ReviewScopeSnapshot,staff:array<int,ReviewStaffMember>} $facts */
    private function checkScope(Objective $objective, ?Indicator $indicator, string $scope, ?int $id, ?StrategicContribution $parent, array $facts, string $relationship): void
    {
        if (! $this->scopes->exists($facts, $scope, $id)) {
            $this->invalid('Choose a valid contribution scope.');
        }
        if ($objective->level !== 'company' && ! $this->scopes->withinUnit($facts, $this->scopes->unit($facts, $scope, $id), $objective->annualPlan->unit_id)) {
            $this->invalid('Choose a scope within the objective’s business unit.');
        }
        if ($parent !== null && ($parent->objective_id !== $objective->id || ! $this->scopes->contains($facts, $parent->scope, $parent->subjectId(), $scope, $id) || ($relationship === 'candidate_result' && $parent->indicator_id !== null && $parent->indicator_id !== $indicator?->id))) {
            $this->invalid('Choose a parent contribution covering this scope and objective.');
        }
    }

    private function parentVersion(Organization $organization, ?StrategicContribution $parent, string $starts, string $ends): ?ContributionDefinition
    {
        if ($parent === null) {
            return null;
        }
        // Lock the parent root while selecting its version; no reverse child lock.
        StrategicContribution::query()->where('organization_id', $organization->id)->whereKey($parent->id)->lockForUpdate()->firstOrFail();
        $version = $parent->definitions()->where('organization_id', $organization->id)->orderByDesc('revision')->firstOrFail();
        if ($starts < $version->starts->toDateString() || $ends > $version->ends->toDateString()) {
            $this->invalid('Keep the contribution within its parent period.');
        }

        return $version;
    }

    /** @param array{structure:ReviewScopeSnapshot,staff:array<int,ReviewStaffMember>} $current */
    private function checkActiveDefinition(Organization $organization, StrategicContribution $record, ContributionDefinition $version, array $current): void
    {
        $objective = $this->objective($organization, $record->objective_id);
        $indicator = $this->indicator($organization, $objective, $record->indicator_id);
        $parent = $record->parent_id === null ? null : StrategicContribution::query()->where('organization_id', $organization->id)->whereKey($record->parent_id)->firstOrFail();
        $starts = $version->starts->toDateString();
        $ends = $version->ends->toDateString();
        $fresh = $this->definition($objective, $indicator, $record->relationship, [
            'title' => $version->title, 'baseline' => $version->baseline, 'target' => $version->target,
            'unit' => $version->unit, 'direction' => $version->direction, 'starts' => $starts,
            'ends' => $ends, 'method' => $version->method, 'measurement_kind' => $version->measurement_kind,
        ]);
        $source = $fresh['source_definition'];
        $snapshot = $version->source_definition;
        if (is_array($source)) {
            ksort($source);
        }
        if ($snapshot !== null) {
            ksort($snapshot);
        }
        if ($fresh['pillar'] !== $version->pillar || $source !== $snapshot) {
            $this->invalid('The strategic source changed. Create a new contribution revision.');
        }
        $effective = $starts === now()->toDateString() ? $current : $this->scopes->facts($organization->id, $starts);
        $this->checkScope($objective, $indicator, $record->scope, $record->subjectId(), $parent, $effective, $record->relationship);
        $this->checkScope($objective, $indicator, $record->scope, $record->subjectId(), $parent, $current, $record->relationship);
        if ($parent !== null) {
            $parentVersion = $parent->definitions()->where('organization_id', $organization->id)->whereKey($version->parent_definition_id)->firstOrFail();
            if ($parentVersion->status !== 'validated' || $starts < $parentVersion->starts->toDateString() || $ends > $parentVersion->ends->toDateString()) {
                $this->invalid('Validate the parent contribution before submitting this revision.');
            }
        }
    }

    /** @return array{StrategicContribution,ContributionDefinition} */
    private function locked(Organization $organization, Membership $member, int $id, int $revision): array
    {
        $record = StrategicContribution::query()->where('organization_id', $organization->id)->whereKey($id)->lockForUpdate()->firstOrFail();
        $current = $record->definitions()->where('organization_id', $organization->id)->orderByDesc('revision')->firstOrFail();
        if ($record->scope === 'employee' && $current->status === 'draft' && $current->created_by !== $member->id && ! $this->scopes->owns($this->scopes->facts($organization->id, now()->toDateString()), $record->scope, $record->subjectId(), $member->id)) {
            throw new AuthorizationException;
        }
        if ($current->revision !== $revision) {
            $this->invalid('The contribution changed. Refresh before continuing.');
        }

        return [$record, $current];
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['contribution' => __($message)]);
    }
}
