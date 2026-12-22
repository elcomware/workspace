<?php

namespace Modules\Payroll\Tests\Feature;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\CreateUnit;
use Modules\Access\Models\Location;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Payroll\Models\PayrollEstimateEmployer;
use Modules\People\Models\Employee;
use Modules\People\Models\EmploymentContract;
use Modules\People\Models\Position;
use Tests\TestCase;

final class ReviewedPayrollDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10));
    }

    public function test_discovery_exposes_only_entity_contracts_and_reserves_version_evidence_for_access_managers(): void
    {
        [$owner, $org, $actor, $entity] = $this->fixture('reviewed-payroll-discovery');
        $term = $this->term($org, $actor, 'SYN-SCOPED');
        $excluded = $this->term($org, $actor, 'SYN-NOT-SCOPED');
        $demo = $this->term($org, $actor, 'SYN-DEMO-ONLY');
        [, , , $foreign] = $this->fixture('reviewed-payroll-foreign-entity');
        DB::table('legal_entities')->where('id', $entity->id)->update(['fiscal_year_start_month' => 7]);
        $payroll = User::factory()->create();
        $ordinary = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $payroll, $payroll->name, 'finance_officer', $actor);
        app(OrganizationProvisioning::class)->addMember($org, $ordinary, $ordinary->name, 'member', $actor);
        $version = PayrollEstimateEmployer::query()->create([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'employment_contract_id' => $term->id,
            'recorded_by' => $actor->id, 'provenance' => 'unverified', 'source_reference' => 'SYN-PRIVATE-CITATION',
            'effective_from' => '2026-06-01', 'effective_to' => '2026-06-30', 'recorded_at' => now(),
        ]);
        PayrollEstimateEmployer::query()->create([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'employment_contract_id' => $demo->id,
            'recorded_by' => $actor->id, 'provenance' => 'synthetic', 'source_reference' => 'SYN-DEMO-ONLY',
            'effective_from' => '2026-06-01', 'recorded_at' => now(),
        ]);
        $url = "/work/{$org->slug}/payroll/reviewed-estimates/discovery";
        $query = "?entity={$entity->id}&assessment_date=2026-06-10&contract_id={$term->id}";
        $this->actingAs($ordinary)->getJson($url.$query)->assertForbidden();
        $this->actingAs($payroll)->getJson($url)->assertUnprocessable()->assertJsonValidationErrors('entity');
        $result = $this->getJson($url.$query)->assertOk()->assertJsonPath('fiscalYearStartsOn', '2025-07-01')
            ->assertJsonPath('fiscalYearEndsOn', '2026-06-30')->assertJsonCount(1, 'contracts')
            ->assertJsonPath('contracts.0.id', $term->id)->assertJsonPath('contracts.0.state', 'not_active')
            ->assertJsonCount(0, 'employerVersions')->assertDontSee('SYN-NOT-SCOPED')->assertDontSee('SYN-DEMO-ONLY')->assertDontSee('100.1234')->assertDontSee('SYN-PRIVATE-CITATION');
        $this->assertStringContainsString('no-store', (string) $result->headers->get('Cache-Control'));
        $this->getJson($url."?entity={$entity->id}&assessment_date=2026-06-10&contract_id={$excluded->id}")->assertNotFound();
        $this->getJson($url."?entity={$foreign->id}&assessment_date=2026-06-10")->assertNotFound();
        $this->actingAs($owner)->getJson($url.$query)->assertOk()->assertJsonPath('employerVersions.0.id', $version->id)
            ->assertJsonPath('employerVersions.0.effectiveFrom', '2026-06-01')->assertDontSee('SYN-PRIVATE-CITATION');
    }

    public function test_discovery_resolves_the_selected_entity_year_without_guessing_earlier_history(): void
    {
        [$owner, $org, $actor, $entity] = $this->fixture('calendar-payroll-discovery');
        $this->travelTo(now()->setDate(2027, 6, 15));
        config(['payroll-estimates.reviewed_draft_estimates' => true]);
        foreach ([['2027-01-01', '2027-06-30'], ['2027-07-01', '2028-06-30']] as [$start, $end]) {
            DB::table('entity_accounting_year_windows')->insert([
                'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'starts_on' => $start, 'ends_on' => $end,
                'start_month' => 7, 'confirmed_by' => $actor->id, 'confirmed_at' => now(),
            ]);
        }
        $url = "/work/{$org->slug}/payroll/reviewed-estimates/discovery?entity={$entity->id}&assessment_date=";
        $this->actingAs($owner)->getJson($url.'2027-06-30')->assertOk()->assertJsonPath('fiscalYearStartsOn', '2027-01-01')
            ->assertJsonPath('fiscalYearEndsOn', '2027-06-30');
        $this->getJson($url.'2027-07-01')->assertOk()->assertJsonPath('fiscalYearStartsOn', '2027-07-01')
            ->assertJsonPath('fiscalYearEndsOn', '2028-06-30')
            ->assertJsonPath('reason', DB::getDriverName() === 'pgsql' ? 'fiscal_year_boundary' : 'requires_postgresql');
        $this->getJson($url.'2026-12-31')->assertOk()->assertJsonPath('fiscalYearStartsOn', null)
            ->assertJsonPath('fiscalYearEndsOn', null)
            ->assertJsonPath('reason', DB::getDriverName() === 'pgsql' ? 'fiscal_year_unavailable' : 'requires_postgresql');
    }

    /** @return array{User, Organization, Membership, LegalEntitySummary} */
    private function fixture(string $slug): array
    {
        $user = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Synthetic draft payroll setup', $slug);
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $user->id)->firstOrFail();
        $entity = app(LegalEntities::class)->primary($org->id);
        $this->assertInstanceOf(LegalEntitySummary::class, $entity);

        return [$user, $org, $actor, $entity];
    }

    private function term(Organization $org, Membership $actor, string $staff, string $base = '100.1234', string $currency = 'XOF'): EmploymentContract
    {
        $unit = app(CreateUnit::class)->handle($org, $actor, ['code' => $staff, 'name' => 'Synthetic team']);
        $location = Location::query()->firstOrCreate(['organization_id' => $org->id, 'name' => 'Synthetic location'], [
            'country' => 'TG', 'city' => 'Synthetic city', 'timezone' => 'UTC',
        ]);
        $position = Position::query()->create([
            'organization_id' => $org->id, 'unit_id' => $unit->id, 'title' => 'Synthetic role', 'grade' => 'Synthetic', 'description' => '',
        ]);
        $employee = Employee::query()->create([
            'organization_id' => $org->id, 'staff_no' => $staff, 'legal_name' => $staff, 'location_id' => $location->id, 'hired_on' => '2026-01-01',
        ]);

        return EmploymentContract::query()->create([
            'organization_id' => $org->id, 'employee_id' => $employee->id, 'position_id' => $position->id,
            'category' => 'permanent', 'starts' => '2026-01-01', 'ends' => null,
            'base_pay' => $base, 'frequency' => 'monthly', 'currency' => $currency,
        ]);
    }
}
