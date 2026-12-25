<?php

use App\Contracts\Calendar\CalendarKind;
use App\Contracts\Calendar\CalendarWindow;
use App\Models\Membership;
use App\Models\User;
use App\Support\WorkspaceCalendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Learning\Actions\CreateCurriculumNode;
use Modules\Learning\Actions\CreateLearningOffering;
use Modules\Learning\Actions\DecideLearningRegistration;
use Modules\Learning\Actions\OpenLearningOffering;
use Modules\Learning\Actions\PublishCurriculumRelease;
use Modules\Learning\Actions\RecordLearningAttendance;
use Modules\Learning\Actions\RequestLearningRegistration;
use Modules\Learning\Actions\ReviewCurriculumTranslation;
use Modules\Learning\Actions\SaveCurriculumTranslation;
use Modules\Learning\Actions\ScheduleLearningSession;
use Modules\Learning\Actions\SetLearningFacilitator;
use Modules\Learning\Services\LearningReports;
use Modules\Learning\Services\LearningSessionTiming;
use Tests\TestCase;

final class LearningSessionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_timezone_validation_rejects_missing_or_ambiguous_local_time(): void
    {
        expect(LearningSessionTiming::resolve('2027-02-05', '09:00', '11:00', 'Africa/Lome')['start'])->toBe('2027-02-05T09:00:00+00:00');
        expect(fn () => LearningSessionTiming::resolve('2027-03-14', '02:30', '04:00', 'America/New_York'))->toThrow(InvalidArgumentException::class);
        expect(fn () => LearningSessionTiming::resolve('2027-11-07', '01:30', '03:00', 'America/New_York'))->toThrow(InvalidArgumentException::class);
    }

    public function test_session_schedule_and_attendance_are_exact_offering_scoped(): void
    {
        $owner = User::factory()->create();
        $organization = app(BootstrapOrganization::class)->handle($owner, 'Synthetic sessions', 'learning-sessions');
        $actor = Membership::query()->where('organization_id', $organization->id)->where('user_id', $owner->id)->sole();
        $parent = null;
        foreach (['course', 'module', 'unit', 'lesson'] as $kind) {
            $node = app(CreateCurriculumNode::class)->handle($organization, $actor, $parent, $kind, 'en');
            foreach (['en', 'fr'] as $locale) {
                $translation = app(SaveCurriculumTranslation::class)->handle($organization, $actor, $node->id, $locale, 0, $kind, 'Notes');
                app(ReviewCurriculumTranslation::class)->handle($organization, $actor, $node->id, $locale, $translation->revision);
            }
            $parent = $node->id;
            if ($kind === 'course') {
                $root = $node->id;
            }
        }
        $release = app(PublishCurriculumRelease::class)->handle($organization, $actor, $root, ['en', 'fr'], 0);
        $offering = app(CreateLearningOffering::class)->handle($organization, $actor, $release->id, $root, 'en', 'cohort', 10, now()->subDay(), now()->addDays(10));
        $other = app(CreateLearningOffering::class)->handle($organization, $actor, $release->id, $root, 'en', 'cohort', 10, now()->subDay(), now()->addDays(10));
        app(OpenLearningOffering::class)->handle($organization, $actor, $offering->id);
        app(OpenLearningOffering::class)->handle($organization, $actor, $other->id);
        $learner = User::factory()->create();
        $registration = app(RequestLearningRegistration::class)->handle($learner, $offering->public_key);
        $grant = app(DecideLearningRegistration::class)->handle($organization, $actor, $registration->id, 'approve', null);
        $otherLearner = User::factory()->create();
        $otherRegistration = app(RequestLearningRegistration::class)->handle($otherLearner, $other->public_key);
        $otherGrant = app(DecideLearningRegistration::class)->handle($organization, $actor, $otherRegistration->id, 'approve', null);
        $schedule = app(ScheduleLearningSession::class);
        $day = now()->addDay()->toDateString();
        $session = $schedule->save($organization, $actor, $offering->id, null, 0, ['en' => 'Workshop', 'fr' => 'Atelier'], $day, '09:00', '11:00', 'Africa/Lome', 'online', null, 'https://example.test/synthetic-meeting');
        expect($session->revision)->toBe(1);
        $calendarPath = '/portal/learning/calendar?anchor='.$day.'&view=month&timezone=Africa%2FLome';
        $this->withoutVite()->actingAs($learner)->get('/portal')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('highlights.nextSession.title', 'Workshop')->where('highlights.latestOrder', null));
        $this->withoutVite()->actingAs($learner)->get($calendarPath)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('portal/learning-calendar')->where('calendar.entries.0.title', 'Workshop')->missing('calendar.entries.0.joinUrl')->where('calendar.entries.0.kind', 'learning'));
        $previousDay = Carbon::parse($day)->subDay()->toDateString();
        $this->get('/portal/learning/calendar?anchor='.$previousDay.'&view=day&timezone=Pacific%2FHonolulu')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('calendar.entries.0.date', $previousDay)->where('calendar.timezone', 'Pacific/Honolulu'));
        $this->get('/portal/learning/calendar?anchor='.$day.'&view=invalid')->assertStatus(422);
        $this->get('/portal/learning/'.$grant->id.'?node='.$root.'&locale=fr')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('course.path.nextSession.id', $session->id)->where('course.path.nextSession.title', 'Atelier')->missing('course.path.nextSession.joinUrl'));
        $this->get('/portal/learning/'.$grant->id.'/sessions/'.$session->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('portal/learning-session')->where('session.joinUrl', 'https://example.test/synthetic-meeting'));
        $this->get('/portal/learning/'.$grant->id.'/sessions/'.$session->id.'/ics')->assertOk()->assertSee('BEGIN:VCALENDAR')->assertDontSee('synthetic-meeting');
        $this->actingAs($otherLearner)->get($calendarPath)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('calendar.entries', []));
        $this->get('/portal/learning/'.$grant->id.'/sessions/'.$session->id)->assertNotFound();
        $this->get('/portal/learning/'.$otherGrant->id.'?node='.$root)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('course.path.nextSession', null));
        $window = new CalendarWindow($day, $day);
        $staffCalendar = app(WorkspaceCalendar::class)->read($owner, $organization, $window);
        expect(collect($staffCalendar->entries)->where('kind', CalendarKind::Learning)->first()?->id)->toBe($session->id);
        $path = "/work/{$organization->slug}/learning/sessions";
        $this->withoutVite()->actingAs($owner)->get($path.'?offering='.$offering->id.'&session='.$session->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('learning/sessions')->where('selected.id', $session->id)->where('selected.joinUrl', 'https://example.test/synthetic-meeting')->missing('sessions.rows.0.joinUrl')->where('roster.total', 1));
        $this->actingAs($learner)->get($path.'?session='.$session->id)->assertNotFound();
        expect(fn () => $schedule->save($organization, $actor, $offering->id, $session->id, 0, ['en' => 'Stale'], $day, '09:00', '11:00', 'Africa/Lome', 'online', null, 'https://example.test/meeting'))->toThrow(ValidationException::class);
        $session = $schedule->save($organization, $actor, $offering->id, $session->id, 1, ['en' => 'Workshop', 'fr' => 'Atelier'], $day, '10:00', '12:00', 'Africa/Lome', 'online', null, 'https://example.test/synthetic-meeting');
        $facilitator = Membership::query()->create(['organization_id' => $organization->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
        app(SetLearningFacilitator::class)->handle($organization, $actor, $offering->id, $facilitator->id, true);
        $session = $schedule->save($organization, $actor, $offering->id, $session->id, 2, ['en' => 'Workshop', 'fr' => 'Atelier'], $day, '10:00', '12:00', 'Africa/Lome', 'online', null, 'https://example.test/synthetic-meeting', $facilitator->id);
        expect($session->instructor_id)->toBe($facilitator->id);
        expect(fn () => $schedule->save($organization, $actor, $other->id, null, 0, ['en' => 'Other'], $day, '10:00', '12:00', 'Africa/Lome', 'online', null, 'https://example.test/other', $facilitator->id))->toThrow(ValidationException::class);
        $this->actingAs($facilitator->user)->get($path.'?offering='.$offering->id.'&session='.$session->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canManage', false)->where('selected.canEdit', false));
        $this->get($path.'?offering='.$other->id)->assertNotFound();
        $anotherSession = $schedule->save($organization, $actor, $other->id, null, 0, ['en' => 'Private other cohort'], $day, '10:00', '12:00', 'Africa/Lome', 'online', null, 'https://example.test/other');
        $facilitatorCalendar = app(WorkspaceCalendar::class)->read($facilitator->user, $organization, $window);
        expect(collect($facilitatorCalendar->entries)->where('kind', CalendarKind::Learning)->pluck('id')->all())->toBe([$session->id]);
        $schedule->cancel($organization, $actor, $anotherSession->id, 1, 'Schedule changed');
        $this->actingAs($otherLearner)->get('/portal/learning/'.$otherGrant->id.'/sessions/'.$anotherSession->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('session.state', 'cancelled')->where('session.joinUrl', null));
        $this->get('/portal/learning/'.$otherGrant->id.'/sessions/'.$anotherSession->id.'/ics')->assertNotFound();

        $attendance = app(RecordLearningAttendance::class);
        expect(fn () => $attendance->record($organization, $facilitator, $session->id, $grant->id, 0, 'attended', null))->toThrow(ValidationException::class);
        $this->travelTo(now()->addDay()->setTime(11, 0));
        expect(fn () => $attendance->record($organization, $facilitator, $session->id, $otherGrant->id, 0, 'attended', null))->toThrow(ValidationException::class);
        $attendance->record($organization, $facilitator, $session->id, $grant->id, 0, 'attended', null);
        expect(fn () => $attendance->record($organization, $facilitator, $session->id, $grant->id, 0, 'absent', 'Stale'))->toThrow(ValidationException::class);
        $attendance->record($organization, $actor, $session->id, $grant->id, 1, 'excused', 'Corrected attendance.');
        expect(DB::table('learning_session_attendance')->where('session_id', $session->id)->orderBy('revision')->pluck('status')->all())->toBe(['attended', 'excused']);
        app(SetLearningFacilitator::class)->handle($organization, $actor, $offering->id, $facilitator->id, false);
        expect(fn () => $attendance->record($organization, $facilitator, $session->id, $grant->id, 2, 'attended', 'Denied'))->toThrow(ValidationException::class);
        expect(DB::table('learning_completion_records')->count())->toBe(0);
        $report = "/work/{$organization->slug}/learning/reports";
        $this->actingAs($owner)->getJson($report.'?days=30')->assertOk()
            ->assertJsonPath('metrics.enrolled', 2)
            ->assertJsonPath('metrics.completed', 0)
            ->assertJsonPath('metrics.expiring', 2)
            ->assertJsonPath('cohorts.rows.0.attendance', null)
            ->assertJsonPath('cohorts.rows.0.attendanceObservations', 0)
            ->assertJsonPath('breakdown.notStarted', 2);
        $this->actingAs($owner)->getJson($report.'?cohort='.$offering->id)->assertOk()
            ->assertJsonPath('metrics.enrolled', 1)->assertJsonPath('cohorts.total', 1);
        $this->actingAs($owner)->getJson($report.'?locale=fr')->assertOk()
            ->assertJsonPath('metrics.enrolled', 0)->assertJsonPath('cohorts.total', 0);
        $this->actingAs($owner)->get($report.'?export=1')->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $attendance->record($organization, $actor, $session->id, $grant->id, 2, 'absent', 'Rechecked.');
        $this->actingAs($owner)->getJson($report.'?cohort='.$offering->id)->assertOk()
            ->assertJsonPath('cohorts.rows.0.attendance', 0)
            ->assertJsonPath('cohorts.rows.0.attendanceObservations', 1)
            ->assertJsonPath('attendance.0.weeks.0.rate', 0);
        $attendance->record($organization, $actor, $session->id, $grant->id, 3, 'attended', 'Final correction.');
        $this->getJson($report.'?cohort='.$offering->id)->assertOk()
            ->assertJsonPath('cohorts.rows.0.attendance', 100)
            ->assertJsonPath('cohorts.rows.0.attendanceObservations', 1);
        $reports = app(LearningReports::class);
        $countQueries = function (?int $cohort) use ($reports, $organization) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $reports->load($organization, 30, null, $cohort, 'all', 1, 5);

                return count(DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
            }
        };
        expect($countQueries(null))->toBe($countQueries($offering->id))->toBeLessThanOrEqual(20);
        $this->actingAs($facilitator->user)->get($report)->assertForbidden();

    }
}
