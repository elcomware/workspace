<?php

namespace Modules\Payroll\Tests\Feature;

use App\Contracts\Access\Approvals;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Access\Actions\CreateUnit;
use Modules\Access\Models\AuditEvent;
use Modules\Access\Models\Location;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Payroll\Models\PayrollEstimateEmployer;
use Modules\Payroll\Models\PayrollEstimateParameterVersion;
use Modules\Payroll\Models\PayRule;
use Modules\Payroll\Models\PayRun;
use Modules\Payroll\Models\Payslip;
use Modules\People\Models\Employee;
use Modules\People\Models\EmploymentContract;
use Modules\People\Models\Position;
use Tests\TestCase;

final class DraftPayrollEstimateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10));
    }

    public function test_explicit_employer_and_prospective_parameter_versions_do_not_change_historical_payroll(): void
    {
        [$owner, $org, $actor, $entity] = $this->fixture('payroll-estimate-versions');
        $term = $this->term($org, $actor, 'SYNTHETIC-A');
        $legacy = $this->term($org, $actor, 'SYNTHETIC-B');
        $historical = $this->historical($org, $actor, $term);
        $before = $historical->refresh()->getRawOriginal();
        $beforeTerm = $term->refresh()->getRawOriginal();
        $sibling = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Same-currency entity', 'legal_form' => 'SARL', 'country' => $entity->country]);
        $base = "/work/{$org->slug}/payroll/estimate-setup";
        $this->actingAs($owner);

        $first = $this->getJson($base.'?entity='.$entity->id)->assertOk()->assertJsonPath('parametersState', 'unconfigured')
            ->assertJsonCount(0, 'eligibleContracts')->assertJsonCount(2, 'contractChoices')
            ->assertJsonPath('contractChoices.0.previewEmployerId', null)->assertJsonMissingPath('contractChoices.0.base')
            ->assertJsonCount(2, 'entityChoices');
        $this->assertStringContainsString('no-store', (string) $first->headers->get('Cache-Control'));

        $this->postJson($base.'/preview', $this->preview($entity->id, $term->id))->assertUnprocessable()->assertJsonValidationErrors('contract_id');
        $this->postJson($base.'/employers', $this->employer($entity->id, $term->id))->assertCreated()
            ->assertJsonPath('assertion.entityId', $entity->id);
        $assignment = PayrollEstimateEmployer::query()->sole();
        $this->assertSame($actor->id, $assignment->recorded_by);

        $this->getJson($base.'?entity='.$entity->id)->assertOk()->assertJsonCount(1, 'eligibleContracts')
            ->assertJsonPath('eligibleContracts.0.contractId', $term->id)->assertJsonMissingPath('eligibleContracts.0.base');
        $this->getJson($base.'?entity='.$sibling->id)->assertOk()->assertJsonCount(0, 'eligibleContracts');
        $this->postJson($base.'/preview', $this->preview($entity->id, $term->id))->assertUnprocessable()->assertJsonValidationErrors('policy');
        $this->postJson($base.'/preview', $this->preview($entity->id, $legacy->id))->assertUnprocessable()->assertJsonValidationErrors('contract_id');
        $this->postJson($base.'/preview', $this->preview($sibling->id, $term->id))->assertUnprocessable()->assertJsonValidationErrors('contract_id');

        $original = $this->postJson($base.'/parameters', $this->parameter($entity->id, '50', '2026-05-01'))->assertCreated()->json('parameter.id');
        $this->assertIsInt($original);
        $this->postJson($base.'/preview', $this->preview($entity->id, $term->id))->assertOk()
            ->assertJsonPath('estimate.amount', '50.0617')->assertJsonPath('estimate.base', '100.1234')->assertJsonPath('estimate.baseFrequency', 'monthly')
            ->assertJsonPath('estimate.parameter.id', $original)->assertJsonMissingPath('estimate.net');

        $future = $this->postJson($base.'/parameters', $this->parameter($entity->id, '25.0000', '2026-07-01', '2026-07-10'))->assertCreated()->json('parameter.id');
        $this->assertIsInt($future);
        $this->postJson($base.'/preview', $this->preview($entity->id, $term->id))->assertOk()->assertJsonPath('estimate.parameter.id', $original);
        $this->postJson($base.'/preview', $this->preview($entity->id, $term->id, '2026-07-10'))->assertUnprocessable()->assertJsonValidationErrors('policy');
        $this->postJson($base.'/parameters', $this->parameter($entity->id, '0', '2026-07-01', '2026-07-10', 'fixed'))->assertCreated();
        $this->postJson($base.'/preview', $this->preview($entity->id, $term->id, '2026-07-10'))->assertOk()
            ->assertJsonPath('estimate.amount', '0.0000')->assertJsonPath('estimate.parameter.method', 'fixed');
        $this->postJson($base.'/preview', $this->preview($entity->id, $term->id, '2026-07-11'))->assertUnprocessable()->assertJsonValidationErrors('policy');
        $this->assertSame('50.0000', PayrollEstimateParameterVersion::query()->findOrFail($original)->value);
        $this->assertSame('25.0000', PayrollEstimateParameterVersion::query()->findOrFail($future)->value);

        $this->postJson($base.'/employers', $this->employer($sibling->id, $term->id, '2026-08-01'))->assertCreated();
        $this->postJson($base.'/preview', $this->preview($entity->id, $term->id))->assertOk()->assertJsonPath('estimate.employerAssertionId', $assignment->id);
        $this->postJson($base.'/preview', $this->preview($entity->id, $term->id, '2026-08-01'))->assertUnprocessable()->assertJsonValidationErrors('contract_id');
        $this->getJson($base.'?entity='.$sibling->id.'&assessment_date=2026-08-01')->assertOk()->assertJsonPath('eligibleContracts.0.contractId', $term->id);
        $this->assertSame($before, $historical->refresh()->getRawOriginal());
        $this->assertSame($beforeTerm, $term->refresh()->getRawOriginal());
        $this->assertSame(1, PayRun::count());
        $this->assertSame(1, Payslip::count());
        $this->assertSame(0, PayRule::count());
        $audit = AuditEvent::query()->where('action', 'payroll.estimate_employer.recorded')->orderBy('id')->firstOrFail();
        $this->assertEquals(['entity_id' => $entity->id, 'employment_contract_id' => $term->id, 'provenance' => 'synthetic'], $audit->changes);
    }

    public function test_permissions_production_guard_and_setting_validation(): void
    {
        [$owner, $org, $actor, $entity] = $this->fixture('payroll-estimate-perms');
        [, $otherOrg, $otherActor, $otherEntity] = $this->fixture('foreign-payroll-estimate');
        $foreignTerm = $this->term($otherOrg, $otherActor, 'FOREIGN');
        $term = $this->term($org, $actor, 'SCOPED');
        $nonPayroll = User::factory()->create();
        $finance = User::factory()->create();
        $provision = app(OrganizationProvisioning::class);
        $provision->addMember($org, $nonPayroll, 'Ordinary user', 'member', $actor);
        $newFinance = $provision->addMember($org, $finance, 'Payroll manager', 'finance_officer', $actor);
        $url = "/work/{$org->slug}/payroll/estimate-setup";

        $this->actingAs($nonPayroll)->getJson($url)->assertForbidden();
        $this->postJson($url.'/preview', $this->preview($entity->id, $term->id))->assertForbidden();
        $this->actingAs($finance)->getJson($url)->assertOk()->assertJsonPath('canRecordEmployer', false)->assertJsonCount(0, 'contractChoices');
        $this->postJson($url.'/employers', $this->employer($entity->id, $term->id))->assertForbidden();
        $this->postJson($url.'/parameters', $this->parameter($entity->id, '100.0001'))->assertUnprocessable()->assertJsonValidationErrors('value');
        $this->postJson($url.'/parameters', $this->parameter($entity->id, '6.12345'))->assertUnprocessable()->assertJsonValidationErrors('value');
        $this->postJson($url.'/parameters', $this->parameter($entity->id, '15.0000'))->assertCreated();
        $this->assertSame($newFinance->id, PayrollEstimateParameterVersion::query()->sole()->recorded_by);
        $this->actingAs($owner)->postJson($url.'/employers', $this->employer($entity->id, $foreignTerm->id))->assertNotFound();
        $this->postJson($url.'/employers', $this->employer($otherEntity->id, $term->id))->assertNotFound();
        $this->postJson($url.'/preview', $this->preview($entity->id, $foreignTerm->id))->assertNotFound();
        $this->postJson($url.'/employers', $this->employer($entity->id, $term->id, '2025-12-31'))->assertUnprocessable()->assertJsonValidationErrors('effective_from');
        $this->postJson($url.'/employers', $this->employer($entity->id, $term->id))->assertCreated();
        $this->postJson($url.'/preview', $this->preview($entity->id, $term->id))->assertUnprocessable()->assertJsonValidationErrors('policy');

        // Fail closed even when the configured environment and the runtime disagree.
        config(['app.env' => 'production']);
        $this->getJson($url)->assertOk()->assertJsonPath('canPreview', false)->assertJsonPath('canUseSynthetic', false)
            ->assertJsonCount(0, 'versions')->assertJsonCount(0, 'eligibleContracts')->assertJsonPath('contractChoices.0.previewEmployerId', null);
        $this->postJson($url.'/preview', $this->preview($entity->id, $term->id))->assertUnprocessable()->assertJsonValidationErrors('policy');
        $this->postJson($url.'/employers', $this->employer($entity->id, $term->id))->assertUnprocessable()->assertJsonValidationErrors('provenance');
        $this->postJson($url.'/parameters', $this->parameter($entity->id, '50'))->assertUnprocessable()->assertJsonValidationErrors('provenance');
        $this->postJson($url.'/parameters', array_replace($this->parameter($entity->id, '50'), ['provenance' => 'verified']))
            ->assertUnprocessable()->assertJsonValidationErrors('provenance');
        $this->postJson($url.'/parameters', array_replace($this->parameter($entity->id, '50'), ['provenance' => 'unverified']))
            ->assertCreated()->assertJsonPath('parameter.provenance', 'unverified');
        $this->postJson($url.'/preview', $this->preview($entity->id, $term->id))->assertUnprocessable()->assertJsonValidationErrors('policy');
        $this->assertSame(1, PayrollEstimateEmployer::count());
        $this->assertSame(2, PayrollEstimateParameterVersion::count());
        $this->assertSame(0, Payslip::count());
    }

    public function test_postgresql_exact_decimal_and_no_inferred_proration_or_fx(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('SQLite cannot preserve the large persisted base at scale four.');
        }
        [$owner, $org, $actor, $entity] = $this->fixture('payroll-estimate-scale');
        $term = $this->term($org, $actor, 'BIG-BASE', '1234567890123456.1200');
        $mismatch = $this->term($org, $actor, 'MISMATCH', '20.0000', 'XAF');
        $url = "/work/{$org->slug}/payroll/estimate-setup";
        $this->actingAs($owner)->postJson($url.'/employers', $this->employer($entity->id, $term->id))->assertCreated();
        $this->postJson($url.'/employers', $this->employer($entity->id, $mismatch->id))->assertCreated();
        $this->postJson($url.'/parameters', $this->parameter($entity->id, '25.0000'))->assertCreated();
        $this->postJson($url.'/preview', $this->preview($entity->id, $term->id, '2026-06-01'))->assertOk()
            ->assertJsonPath('estimate.base', '1234567890123456.1200')->assertJsonPath('estimate.amount', '308641972530864.0300');
        $this->postJson($url.'/preview', $this->preview($entity->id, $mismatch->id))->assertUnprocessable()->assertJsonValidationErrors('contract_id');
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'eligibleContracts');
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

    private function historical(Organization $org, Membership $actor, EmploymentContract $term): Payslip
    {
        $approval = app(Approvals::class)->open($org, $actor, 'Synthetic old payroll');
        $run = PayRun::query()->create([
            'organization_id' => $org->id, 'starts' => '2026-01-01', 'ends' => '2026-01-31', 'currency' => 'XOF',
            'status' => 'draft', 'prepared_by' => $actor->id, 'approval_id' => $approval,
        ]);

        return Payslip::query()->create([
            'organization_id' => $org->id, 'run_id' => $run->id, 'contract_id' => $term->id,
            'gross' => '100.0000', 'deductions' => '2.0000', 'net' => '98.0000', 'status' => 'approved',
        ]);
    }

    /** @return array<string, int|string|null> */
    private function employer(int $entity, int $contract, string $starts = '2026-06-01'): array
    {
        return ['entity' => $entity, 'contract_id' => $contract, 'provenance' => 'synthetic', 'source_reference' => 'Synthetic assertion',
            'effective_from' => $starts, 'effective_to' => null];
    }

    /** @return array<string, int|string|null> */
    private function parameter(int $entity, string $value, string $starts = '2026-06-01', ?string $ends = null, string $method = 'percent_of_base'): array
    {
        return ['entity' => $entity, 'provenance' => 'synthetic', 'source_reference' => 'Synthetic training parameter',
            'effective_from' => $starts, 'effective_to' => $ends, 'code' => 'TRAINING', 'label' => 'Training estimate', 'method' => $method, 'value' => $value];
    }

    /** @return array<string, int|string> */
    private function preview(int $entity, int $contract, string $date = '2026-06-10'): array
    {
        return ['entity' => $entity, 'contract_id' => $contract, 'assessment_date' => $date, 'code' => 'TRAINING'];
    }
}
