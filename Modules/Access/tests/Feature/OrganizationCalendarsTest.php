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
