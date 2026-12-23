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
use Modules\Strategy\Models\ContributionCheckin;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicContribution;

/** Independent evidence review; never writes an indicator measurement or appraisal score. */
final class ContributionCheckins
{
    public function __construct(private readonly ContributionScope $scopes, private readonly AuditTrail $audit, private readonly ContributionReportingWindows $windows) {}

    /** @param array<string,mixed> $data */
    public function submit(Organization $organization, Membership $actor, int $id, int $definitionId, int $expectedRevision, array $data): ContributionCheckin
    {
        $this->scopes->actor($organization, $actor);
        $entry = $this->validate($data);

        return DB::transaction(function () use ($organization, $actor, $id, $definitionId, $expectedRevision, $entry): ContributionCheckin {
            $record = $this->lock($organization, $id);
            [$member, $admin] = $this->scopes->actor($organization, $actor);
            $current = $this->scopes->facts($organization->id, now()->toDateString());
            if (! $admin && ! $this->scopes->owns($current, $record->scope, $record->subjectId(), $member->id)) {
                throw new AuthorizationException;
            }
            $query = ContributionCheckin::query()->where('organization_id', $organization->id)->where('contribution_id', $id);
            $previous = (clone $query)->whereDate('period_start', $entry['period_start'])->whereDate('period_end', $entry['period_end'])->orderByDesc('revision')->first();
            if (($previous !== null ? $previous->revision : 0) !== $expectedRevision || $previous?->status === 'submitted') {
                $this->invalid('The check-in changed. Refresh before continuing.');
            }
            // Existing period revisions remain bound to the first validated definition, despite later changes.
            $versions = $record->definitions()->where('organization_id', $organization->id)->where('status', 'validated');
            $pinned = $this->windows->pinned($organization->id, $id, $entry['period_start'], $entry['period_end']);
            if ($previous !== null || $pinned !== null) {
                if ($previous !== null && $pinned !== null && $previous->definition_id !== $pinned) {
                    $this->invalid('Use the validated contribution definition for this period.');
                }
                $versions->whereKey($previous->definition_id ?? $pinned);
            } else {
                $versions->whereDate('starts', '<=', $entry['period_start'])->whereDate('ends', '>=', $entry['period_end'])->orderByDesc('revision');
            }
            $definition = $versions->firstOrFail();
            if ($definition->id !== $definitionId || $entry['kind'] !== $definition->measurement_kind || $entry['period_start'] < $definition->starts->toDateString() || $entry['period_end'] > $definition->ends->toDateString()) {
                $this->invalid('Use the validated contribution definition for this period.');
            }
            $this->checkScope($organization, $record, $current, $entry['period_start'], $entry['period_end'], $entry['observed_on']);
            if ((clone $query)->whereDate('period_start', '<=', $entry['period_end'])->whereDate('period_end', '>=', $entry['period_start'])
                ->where(fn ($q) => $q->whereDate('period_start', '<>', $entry['period_start'])->orWhereDate('period_end', '<>', $entry['period_end']))->exists()) {
                $this->invalid('This check-in overlaps an existing reporting period.');
            }
            $checkin = ContributionCheckin::create($entry + ['organization_id' => $organization->id, 'contribution_id' => $id, 'definition_id' => $definitionId, 'revision' => $expectedRevision + 1, 'previous_id' => $previous?->id, 'status' => 'submitted', 'submitted_by' => $member->id, 'submitted_at' => now()]);
            $this->audit->record($organization, $member, 'strategy.contribution.checkin.submitted', 'contribution_checkin', $checkin->id, ['contribution_id' => $id, 'revision' => $checkin->revision]);

            return $checkin;
        });
    }

    public function decide(Organization $organization, Membership $actor, int $entryId, string $decision, string $reason): ContributionCheckin
    {
        $this->scopes->actor($organization, $actor);
        if (! in_array($decision, ['validated', 'returned'], true) || ($decision === 'returned' && trim($reason) === '') || mb_strlen($reason) > 1500) {
            $this->invalid('Choose a decision and explain a return.');
        }

        return DB::transaction(function () use ($organization, $actor, $entryId, $decision, $reason): ContributionCheckin {
            $entry = ContributionCheckin::query()->where('organization_id', $organization->id)->whereKey($entryId)->firstOrFail();
            $record = $this->lock($organization, $entry->contribution_id);
            $entry->refresh();
            [$member, $admin] = $this->scopes->actor($organization, $actor);
            $current = $this->scopes->facts($organization->id, now()->toDateString());
            $observed = $this->scopes->facts($organization->id, $entry->observed_on->toDateString());
            $parent = $this->parent($organization, $record);
            if ($entry->submitted_by === $member->id || $this->scopes->owns($current, $record->scope, $record->subjectId(), $member->id) || $this->scopes->owns($observed, $record->scope, $record->subjectId(), $member->id) || (! $admin && ! $this->scopes->supervises($current, $record->scope, $record->subjectId(), $member->id, $parent?->scope === 'team' ? $parent->team_id : null))) {
                throw new AuthorizationException;
            }
            if ($entry->status !== 'submitted') {
                $this->invalid('The check-in changed. Refresh before continuing.');
            }
            if ($decision === 'validated') {
                $definition = $record->definitions()->where('organization_id', $organization->id)->whereKey($entry->definition_id)->where('status', 'validated')->firstOrFail();
                if ($entry->period_start->lt($definition->starts) || $entry->period_end->gt($definition->ends)) {
                    $this->invalid('Use the validated contribution definition for this period.');
                }
                $this->checkScope($organization, $record, $current, $entry->period_start->toDateString(), $entry->period_end->toDateString(), $entry->observed_on->toDateString());
            }
            $entry->update(['status' => $decision, 'decided_by' => $member->id, 'decided_at' => now(), 'decision_reason' => trim($reason) === '' ? null : trim($reason)]);
            $this->audit->record($organization, $member, 'strategy.contribution.checkin.'.$decision, 'contribution_checkin', $entry->id, ['contribution_id' => $record->id, 'revision' => $entry->revision]);

            return $entry;
        });
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     */
    private function validate(array $data): array
    {
        if (array_diff(array_keys($data), ['period_start', 'period_end', 'observed_on', 'kind', 'value', 'numerator', 'denominator', 'note']) !== []) {
            $this->invalid('Remove unsupported contribution fields.');
        }
        $number = ['nullable', 'string', 'regex:/^-?(?:0|[1-9][0-9]{0,13})(?:\.[0-9]{1,6})?$/D'];
        $valid = Validator::make($data, [
            'period_start' => ['required', 'date_format:Y-m-d'], 'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start', 'before_or_equal:today'],
            'observed_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start', 'before_or_equal:period_end'], 'kind' => ['required', 'in:scalar,ratio'],
            'value' => [...$number, 'required_if:kind,scalar', 'prohibited_if:kind,ratio'], 'numerator' => [...$number, 'required_if:kind,ratio', 'prohibited_if:kind,scalar'], 'denominator' => [...$number, 'required_if:kind,ratio', 'prohibited_if:kind,scalar'], 'note' => ['required', 'string', 'max:2000'],
        ])->validate();
        if ($valid['kind'] === 'ratio') {
            $numerator = BigDecimal::of($valid['numerator']);
            $denominator = BigDecimal::of($valid['denominator']);
            if ($numerator->isNegative() || ! $denominator->isPositive() || $numerator->compareTo($denominator) > 0) {
                $this->invalid('Use a positive denominator and a numerator between zero and the denominator.');
            }
        }

        return $valid;
    }

    private function lock(Organization $organization, int $id): StrategicContribution
    {
        return StrategicContribution::query()->where('organization_id', $organization->id)->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    private function parent(Organization $organization, StrategicContribution $record): ?StrategicContribution
    {
        return $record->parent_id === null ? null : StrategicContribution::query()->where('organization_id', $organization->id)->whereKey($record->parent_id)->firstOrFail();
    }

    /** @param array{structure:ReviewScopeSnapshot,staff:array<int,ReviewStaffMember>} $current */
    private function checkScope(Organization $organization, StrategicContribution $record, array $current, string ...$dates): void
    {
        $objective = Objective::query()->where('organization_id', $organization->id)->whereKey($record->objective_id)->whereNull('archived_at')->with('annualPlan')->firstOrFail();
        $parent = $this->parent($organization, $record);
        $factsByDate = [now()->toDateString() => $current];
        foreach (array_unique($dates) as $date) {
            $factsByDate[$date] ??= $this->scopes->facts($organization->id, $date);
        }
        foreach ($factsByDate as $facts) {
            if (! $this->scopes->exists($facts, $record->scope, $record->subjectId()) || ($objective->level !== 'company' && ! $this->scopes->withinUnit($facts, $this->scopes->unit($facts, $record->scope, $record->subjectId()), $objective->annualPlan->unit_id)) || ($parent !== null && ! $this->scopes->contains($facts, $parent->scope, $parent->subjectId(), $record->scope, $record->subjectId()))) {
                $this->invalid('The contribution scope does not cover the reporting period.');
            }
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['checkin' => __($message)]);
    }
}
