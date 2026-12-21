<?php

namespace Modules\People\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LocationSummary;
use App\Contracts\Access\OrganizationLocations;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\People\Models\Application;
use Modules\People\Models\Criterion;
use Modules\People\Models\Employee;
use Modules\People\Models\HiringStage;
use Modules\People\Models\Interview;
use Modules\People\Models\InterviewScore;
use Modules\People\Models\JobOffer;
use Modules\People\Models\Position;
use Modules\People\Models\Vacancy;

/**
 * The hiring pipeline of the People desk: positions with their interview plan,
 * publication, interview records, decisions and conversion to an employee.
 */
final class HiringDesk
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly CreatePosition $createPosition,
        private readonly IssueJobOffer $issueOffer,
        private readonly HireAcceptedOffer $hire,
        private readonly UpdateEmployeeManager $updateManager,
        private readonly OrganizationLocations $locations,
        private readonly OnboardingDesk $onboarding,
        private readonly ReferenceNumbers $numbers,
    ) {}

    /**
     * Creates or edits a position with its vacancy. Stages and criteria are
     * locked once the vacancy has applications.
     *
     * @param  array{title: string, unit_id: int, location_id: int|null, closing: string|null, description: string, stages: list<string>, criteria: list<string>}  $data
     */
    public function saveRole(Organization $organization, Membership $actor, ?Vacancy $vacancy, array $data): Vacancy
    {
        if ($data['location_id'] !== null) {
            $ids = array_map(static fn (LocationSummary $l): int => $l->id, $this->locations->forOrganization($organization->id));
            if (! in_array($data['location_id'], $ids, true)) {
                throw ValidationException::withMessages(['location_id' => 'Selected location does not belong to this organisation.']);
            }
        }

        return DB::transaction(function () use ($organization, $actor, $vacancy, $data): Vacancy {
            $closes = $data['closing'] !== null && $data['closing'] !== '' ? Carbon::parse($data['closing'])->endOfDay() : null;

            if ($vacancy === null) {
                $position = $this->createPosition->handle($organization, $actor, [
                    'unit_id' => $data['unit_id'],
                    'title' => $data['title'],
                    'grade' => 'L3',
                    'reports_to_id' => null,
                    'description' => $data['description'],
                ]);
                $vacancy = Vacancy::create([
                    'organization_id' => $organization->id,
                    'position_id' => $position->id,
                    'owner_id' => $actor->id,
                    'opens_at' => now(),
                    'closes_at' => $closes,
                    'status' => 'draft',
                    'publication_id' => null,
                    'location_id' => $data['location_id'],
                ]);
            } else {
                if ($vacancy->organization_id !== $organization->id) {
                    abort(404);
                }
                Position::query()->whereKey($vacancy->position_id)->update([
                    'title' => trim($data['title']),
                    'unit_id' => $data['unit_id'],
                    'description' => trim($data['description']),
                ]);
                $vacancy->update(['closes_at' => $closes, 'location_id' => $data['location_id']]);
            }

            if (! Application::query()->where('vacancy_id', $vacancy->id)->exists()) {
                $stageIds = HiringStage::query()->where('vacancy_id', $vacancy->id)->pluck('id');
                Criterion::query()->whereIn('stage_id', $stageIds)->delete();
                HiringStage::query()->whereIn('id', $stageIds)->delete();
                foreach ($data['stages'] as $i => $name) {
                    $stage = HiringStage::create(['organization_id' => $organization->id, 'vacancy_id' => $vacancy->id, 'name' => $name, 'position' => $i + 1]);
                    foreach ($data['criteria'] as $criterion) {
                        Criterion::create(['organization_id' => $organization->id, 'stage_id' => $stage->id, 'name' => $criterion, 'weight' => '1', 'max_score' => '5']);
                    }
                }
            }

            $this->audit->record($organization, $actor, 'people.vacancy.saved', 'vacancy', $vacancy->id, ['title' => $data['title']]);

            return $vacancy;
        });
    }

    /** @param list<int> $vacancyIds */
    public function setStatus(Organization $organization, Membership $actor, array $vacancyIds, string $status): void
    {
        $vacancies = Vacancy::query()->where('organization_id', $organization->id)->whereIn('id', $vacancyIds)->get();
        foreach ($vacancies as $vacancy) {
            if ($status === 'open' && $vacancy->closes_at !== null && $vacancy->closes_at->isPast()) {
                throw ValidationException::withMessages(['status' => 'Move the closing date before publishing this position.']);
            }
            $vacancy->update(['status' => $status, 'opens_at' => $status === 'open' ? now() : $vacancy->opens_at]);
            $this->audit->record($organization, $actor, 'people.vacancy.'.$status, 'vacancy', $vacancy->id, []);
        }
    }

    /**
     * Records the panel's scores for the application's current stage and
     * advances it to the next stage.
     *
     * @param  array<int, int>  $scores  Score (1–5) keyed by criterion id.
     */
    public function recordInterview(Organization $organization, Membership $reviewer, Application $application, array $scores, string $evidence, string $notes): Interview
    {
        if ($application->organization_id !== $organization->id) {
            abort(404);
        }
        if ($application->outcome !== null) {
            throw ValidationException::withMessages(['scores' => 'This application already has a decision.']);
        }

        $stages = HiringStage::query()->where('vacancy_id', $application->vacancy_id)->orderBy('position')->with('criteria')->get();
        $done = Interview::query()->where('application_id', $application->id)->where('status', 'completed')->pluck('stage_id')->all();
        $stage = $stages->first(fn (HiringStage $s): bool => ! in_array($s->id, $done, true));
        if (! $stage instanceof HiringStage) {
            throw ValidationException::withMessages(['scores' => 'Every interview stage is already recorded.']);
        }

        return DB::transaction(function () use ($organization, $reviewer, $application, $scores, $evidence, $notes, $stages, $stage): Interview {
            $interview = Interview::create([
                'organization_id' => $organization->id,
                'application_id' => $application->id,
                'stage_id' => $stage->id,
                'scheduled_at' => now(),
                'status' => 'completed',
                'notes' => 'Evidence · '.trim($evidence)."\n".trim($notes),
            ]);

            foreach ($stage->criteria as $criterion) {
                $score = $scores[$criterion->id] ?? null;
                if ($score === null || $score < 1 || $score > 5) {
                    throw ValidationException::withMessages(['scores' => 'Score every criterion from 1 to 5.']);
                }
                InterviewScore::create([
                    'organization_id' => $organization->id,
                    'interview_id' => $interview->id,
                    'criterion_id' => $criterion->id,
                    'reviewer_id' => $reviewer->id,
                    'score' => number_format($score, 6, '.', ''),
                    'notes' => null,
                ]);
            }

            $next = $stages->first(fn (HiringStage $s): bool => $s->position > $stage->position);
            if ($next instanceof HiringStage) {
                $application->update(['stage_id' => $next->id]);
            }

            $this->audit->record($organization, $reviewer, 'people.interview.recorded', 'application', $application->id, ['stage' => $stage->name]);

            return $interview;
        });
    }

    /**
     * @param  array{outcome: string, reason: string, message: string, salary: float|null, start: string|null, terms: string|null}  $data
     */
    public function decide(Organization $organization, Membership $actor, Application $application, array $data): void
    {
        if ($application->organization_id !== $organization->id) {
            abort(404);
        }
        if ($application->outcome === 'hired') {
            throw ValidationException::withMessages(['outcome' => 'This applicant is already an employee.']);
        }

        DB::transaction(function () use ($organization, $actor, $application, $data): void {
            if ($data['outcome'] === 'offer') {
                $stages = HiringStage::query()->where('vacancy_id', $application->vacancy_id)->count();
                $done = Interview::query()->where('application_id', $application->id)->where('status', 'completed')->distinct()->count('stage_id');
                if ($done < $stages) {
                    throw ValidationException::withMessages(['outcome' => 'Complete the interviews before making an offer.']);
                }
                $offer = JobOffer::query()->where('application_id', $application->id)->where('status', 'issued')->first()
                    ?? $this->issueOffer->handle($organization, $actor, $application, now()->addDays(14)->toDateString(), $data['message']);
                $offer->update([
                    'base_pay' => number_format((float) $data['salary'], 4, '.', ''),
                    'starts_on' => $data['start'],
                    'terms' => $data['terms'],
                ]);
            }

            $application->update([
                'outcome' => $data['outcome'],
                'decision_note' => $data['reason'],
                'message' => $data['message'],
            ]);

            $this->audit->record($organization, $actor, 'people.application.decided', 'application', $application->id, ['outcome' => $data['outcome']]);
        });
    }

    /** Converts an accepted offer into an employee with a reporting line and an onboarding plan. */
    public function convert(Organization $organization, Membership $actor, Application $application, ?int $managerId, int $ownerId): Employee
    {
        if ($application->organization_id !== $organization->id) {
            abort(404);
        }
        $offer = JobOffer::query()->where('application_id', $application->id)->orderByDesc('id')->first();
        if ($application->outcome !== 'offer' || ! $offer instanceof JobOffer) {
            throw ValidationException::withMessages(['owner_id' => 'Make an offer before converting the applicant.']);
        }
        $vacancy = Vacancy::query()->findOrFail($application->vacancy_id);
        $location = $vacancy->location_id ?? ($this->locations->forOrganization($organization->id)[0]->id ?? 0);
        $start = $offer->starts_on?->toDateString() ?? now()->toDateString();

        return DB::transaction(function () use ($organization, $actor, $application, $offer, $managerId, $ownerId, $location, $start): Employee {
            $employee = $this->hire->handle($organization, $actor, $offer, [
                'staff_no' => $this->numbers->next($organization->id, 'employee', $start),
                'location_id' => $location,
                'base_pay' => $offer->base_pay ?? '0',
                'currency' => $organization->currency,
                'hired_on' => $start,
                'onboarding_owner_id' => $ownerId,
            ]);
            if ($managerId !== null) {
                $this->updateManager->handle($organization, $actor, $employee, $managerId);
            }
            $this->onboarding->addMilestones($organization, $employee);
            $application->update(['outcome' => 'hired']);

            return $employee;
        });
    }
}
