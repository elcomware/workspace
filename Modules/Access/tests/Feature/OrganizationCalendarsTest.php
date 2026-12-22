<?php

namespace Modules\Access\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Access\Models\LegalEntity;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

final class OrganizationCalendarsTest extends TestCase
{
    use RefreshDatabase;

    public function test_keeps_company_reporting_history_explicit_and_independent_from_both_entity_calendars(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(Carbon::parse('2026-06-01 12:00'));
        $user = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($user, 'Calendar office', 'calendar-office', 'XOF');
        $member = $org->memberships()->firstOrFail();
        app(CreateLegalEntity::class)->handle($org, $member, ['name' => 'Second entity', 'legal_form' => 'SARL', 'country' => 'TG', 'fiscal_year_start_month' => 10]);
        $url = "/work/{$org->slug}/access/calendars";

        $this->actingAs($user)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('access/calendars')->where('reporting.current', null)->has('entities', 2)
            ->where('entities.0.startMonth', 1)->where('entities.1.startMonth', 10));
        $this->post($url, ['start_month' => 7, 'effective_from' => '2026-05-01'])->assertSessionHasErrors('effective_from');
        $this->post($url, ['start_month' => 7, 'effective_from' => '2026-06-01'])->assertRedirect($url);
        $this->travelTo(Carbon::parse('2026-08-01 12:00'));
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('reporting.current.start', '2026-07-01')->where('reporting.current.end', '2027-06-30'));
        $this->post($url, ['start_month' => 4, 'effective_from' => '2027-04-01'])->assertSessionHasErrors('effective_from');
        $this->post($url, ['start_month' => 4, 'effective_from' => '2027-07-01'])->assertRedirect($url);
        $this->post($url, ['start_month' => 8, 'effective_from' => '2027-07-01'])->assertSessionHasErrors('effective_from');
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('reporting.current.start', '2026-07-01')->where('reporting.scheduled.start', '2027-07-01')
            ->where('reporting.scheduled.end', '2028-03-31'));
        $this->travelTo(Carbon::parse('2028-04-01 12:00'));
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('reporting.current.start', '2028-04-01')->where('reporting.current.end', '2029-03-31')
            ->where('reporting.scheduled', null)->has('reporting.history', 2));
        $this->assertDatabaseCount('organization_reporting_year_rules', 2);
        $this->assertDatabaseHas('legal_entities', ['organization_id' => $org->id, 'fiscal_year_start_month' => 1]);
        $this->assertDatabaseHas('legal_entities', ['organization_id' => $org->id, 'fiscal_year_start_month' => 10]);

        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
    }

    public function test_calendars_and_entity_detail_show_the_same_confirmed_dates_without_guessing_gaps(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(Carbon::parse('2027-04-12 12:00'));
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Calendar office', 'calendar-display', 'XOF');
        $actor = $org->memberships()->firstOrFail();
        $primary = LegalEntity::query()->where('organization_id', $org->id)->where('is_primary', true)->firstOrFail();
        $sibling = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Separate calendar', 'legal_form' => 'SARL', 'country' => 'TG', 'fiscal_year_start_month' => 10]);
        foreach ([
            [$primary->id, '2026-01-01', '2026-12-31', 1],
            [$primary->id, '2027-01-01', '2027-06-30', 7],
            [$primary->id, '2027-07-01', '2028-06-30', 7],
            [$sibling->id, '2025-01-01', '2025-12-31', 1],
            [$sibling->id, '2028-01-01', '2028-12-31', 1],
        ] as [$entity, $start, $end, $month]) {
            DB::table('entity_accounting_year_windows')->insert([
                'organization_id' => $org->id, 'legal_entity_id' => $entity, 'starts_on' => $start, 'ends_on' => $end,
                'start_month' => $month, 'confirmed_by' => $actor->id, 'confirmed_at' => now(),
            ]);
        }

        $access = "/work/{$org->slug}/access";
        $this->actingAs($owner)->get($access.'/calendars')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('reporting.current', null)->where('entities.0.calendar.state', 'confirmed')
            ->where('entities.0.calendar.current.end', '2027-06-30')->where('entities.0.calendar.scheduled.start', '2027-07-01')
            ->where('entities.1.calendar.state', 'unavailable')->where('entities.1.calendar.current', null));
        $this->get($access.'/entities')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('entities.0.accounting_calendar.current.end', '2027-06-30')
            ->where('entities.1.accounting_calendar.current', null));
        $this->getJson($access."/calendars/entities/{$primary->id}?start_month=10")->assertOk()
            ->assertJsonPath('history.0.start', '2026-01-01')->assertJsonPath('scheduled.0.start', '2027-07-01')
            ->assertJsonPath('preview.hasScheduledWindow', true)->assertJsonMissingPath('history.0.confirmed_by');

        // A future contiguous projection is truthful but is not promoted to confirmed history.
        $this->travelTo(Carbon::parse('2029-08-12 12:00'));
        $this->get($access.'/calendars')->assertInertia(fn (Assert $page) => $page
            ->where('entities.0.calendar.state', 'projected')
            ->where('entities.0.calendar.current.start', '2029-07-01')
            ->where('entities.0.calendar.current.confirmed', false));
        $this->assertDatabaseCount('entity_accounting_year_windows', 5);
    }

    public function test_rejects_an_in_place_entity_accounting_calendar_edit_without_changing_other_data(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $user = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($user, 'Calendar office', 'calendar-office', 'XOF');
        $entity = LegalEntity::query()->where('organization_id', $org->id)->firstOrFail();
        $entityUrl = "/work/{$org->slug}/access/entities/{$entity->id}";
        DB::table('fiscal_periods')->insert([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id,
            'starts' => '2025-06-01', 'ends' => '2025-06-30', 'status' => 'closed', 'closed_at' => now(),
        ]);
        $periods = DB::table('fiscal_periods')->where('organization_id', $org->id)->get()->toJson();
        $this->actingAs($user)->patch($entityUrl, ['fiscal_year_start_month' => 8])->assertSessionHasErrors('fiscal_year_start_month');
        expect($entity->refresh()->fiscal_year_start_month)->toBe(1)
            ->and(DB::table('fiscal_periods')->where('organization_id', $org->id)->get()->toJson())->toBe($periods);
        $this->patch($entityUrl, ['name' => 'Updated organisation name', 'fiscal_year_start_month' => 1])->assertSessionHasNoErrors();
        expect($entity->refresh()->name)->toBe('Updated organisation name');
    }
}
