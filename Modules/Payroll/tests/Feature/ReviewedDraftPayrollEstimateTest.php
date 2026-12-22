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
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Access\Actions\CreateUnit;
use Modules\Access\Models\Location;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Payroll\Models\PayrollEstimateEmployer;
use Modules\Payroll\Models\PayrollEstimateParameterVersion;
use Modules\People\Models\Employee;
use Modules\People\Models\EmploymentContract;
use Modules\People\Models\Position;
use Tests\TestCase;

final class ReviewedDraftPayrollEstimateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10));
    }

    public function test_exact_fiscal_payroll_history_requires_two_independent_activations(): void
    {
        [$owner, $org, $actor, $entity] = $this->fixture('reviewed-payroll');
        $term = $this->term($org, $actor, 'PRIVATE-STAFF');
        DB::table('legal_entities')->where('id', $entity->id)->update(['fiscal_year_start_month' => 7]);
        $estimate = "/work/{$org->slug}/payroll/reviewed-estimates/contracts/{$term->id}";
        $inputs = ['entity' => $entity->id, 'assessment_date' => '2026-06-10', 'code' => 'example'];
        $this->actingAs($owner);

        if (DB::getDriverName() !== 'pgsql') {
            $this->postJson($estimate, $inputs)->assertConflict()->assertJsonPath('reason', 'requires_postgresql');

            return;
        }

        $initial = $this->postJson($estimate, $inputs)->assertUnprocessable()->assertJsonValidationErrors('contract_id');
        $initial->assertDontSee('PRIVATE-STAFF');
        $author = User::factory()->create();
        $authorMember = app(OrganizationProvisioning::class)->addMember($org, $author, $author->name, 'executive_director', $actor);
        $reviewer = User::factory()->create();
        $reviewerMember = app(OrganizationProvisioning::class)->addMember($org, $reviewer, $reviewer->name, 'executive_director', $actor);
        $values = ['organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'provenance' => 'unverified',
            'source_reference' => 'Restricted fictional source', 'effective_from' => '2026-06-01', 'effective_to' => '2026-07-31',
            'recorded_at' => now(), 'recorded_by' => $authorMember->id];
        $employer = PayrollEstimateEmployer::query()->create($values + ['employment_contract_id' => $term->id]);
        $parameter = PayrollEstimateParameterVersion::query()->create($values + [
            'code' => 'example', 'label' => 'Fictional parameter', 'method' => 'percent_of_base', 'value' => '12.3456', 'currency' => $entity->currency,
        ]);
        $activation = ['entity' => $entity->id, 'starts_on' => '2026-06-10', 'ends_on' => '2026-06-30'];
        $oldContract = $term->refresh()->getRawOriginal();
        $payRuns = DB::table('pay_runs')->count();
        $payslips = DB::table('payslips')->count();
        $journal = DB::table('journal_entries')->count();
        $root = "/work/{$org->slug}/payroll/estimate-setup";
        foreach (['employers' => [$employer->id, 'employment_relationship', 'none'], 'parameters' => [$parameter->id, 'contractual_base', 'half_even']] as $kind => [$id, $basis, $rounding]) {
            $url = "$root/$kind/$id";
            $this->actingAs($reviewer)->postJson($url.'/internal-use/activate', $activation)->assertUnprocessable()->assertJsonValidationErrors('review');
            $fingerprint = $this->actingAs($owner)->postJson($url.'/review', [
                'entity' => $entity->id, 'reviewer_id' => $reviewerMember->id, 'assessment_date' => '2026-06-10',
                'source_revision' => 'DOC-EXAMPLE-2', 'basis' => $basis, 'rounding_mode' => $rounding, 'rounding_scale' => $rounding === 'none' ? null : 4,
            ])->assertCreated()->json('review.fingerprint');
            $this->actingAs($reviewer)->postJson($url.'/review/decision', [
                'entity' => $entity->id, 'fingerprint' => $fingerprint, 'decision' => 'approved',
            ])->assertOk();
            $this->actingAs($author)->postJson($url.'/internal-use/activate', $activation)->assertUnprocessable()->assertJsonValidationErrors('review');
            if ($kind === 'employers') {
                $this->actingAs($reviewer)->getJson($url.'/review?entity='.$entity->id)->assertOk()
                    ->assertJsonMissingPath('review.snapshot.version.parameters.termCommitment')->assertDontSee('100.1234')->assertDontSee('monthly');
                $term->update(['base_pay' => '100.1235']);
                $this->postJson($url.'/internal-use/activate', $activation)->assertUnprocessable()->assertJsonValidationErrors('review');
                $term->update(['base_pay' => '100.1234', 'frequency' => 'weekly']);
                $this->postJson($url.'/internal-use/activate', $activation)->assertUnprocessable()->assertJsonValidationErrors('review');
                $term->update(['frequency' => 'monthly']);
            }
            $this->actingAs($reviewer)->postJson($url.'/internal-use/activate', array_replace($activation, ['ends_on' => '2026-07-01']))
                ->assertUnprocessable()->assertJsonValidationErrors('ends_on');
            $this->postJson($url.'/internal-use/activate', $activation)->assertCreated()
                ->assertJsonPath('activation.fiscalYearStartsOn', '2025-07-01');
        }

        $discovery = "/work/{$org->slug}/payroll/reviewed-estimates/discovery?entity={$entity->id}&assessment_date=2026-06-10&contract_id={$term->id}";
        $this->getJson($discovery)->assertOk()->assertJsonPath('contracts.0.state', 'candidate')
            ->assertJsonPath('parameters.0.state', 'candidate')->assertJsonPath('employerVersions.0.id', $employer->id)
            ->assertJsonPath('fiscalYearStartsOn', '2025-07-01')->assertDontSee('100.1234')->assertDontSee('Restricted fictional source');
        $created = $this->postJson($estimate, $inputs)->assertCreated()->assertJsonPath('estimate.base', '100.1234')
            ->assertJsonPath('estimate.amount', '12.3608')->assertJsonPath('estimate.frequency', 'monthly');
        $this->assertStringContainsString('no-store', (string) $created->headers->get('Cache-Control'));
        $this->assertSame($oldContract['base_pay'], $term->refresh()->getRawOriginal('base_pay'));
        $this->assertSame($oldContract['frequency'], $term->getRawOriginal('frequency'));

        $term->update(['frequency' => 'weekly']);
        $this->postJson($estimate, $inputs)->assertUnprocessable()->assertJsonValidationErrors('contract_id');
        $term->update(['frequency' => 'monthly', 'base_pay' => '9999999999999987.9988']);
        $this->postJson($estimate, $inputs)->assertUnprocessable()->assertJsonValidationErrors('contract_id');

        // New exact contract terms require a new reviewed assertion; the first estimate is not rewritten.
        $renewed = PayrollEstimateEmployer::query()->create($values + ['employment_contract_id' => $term->id]);
        $renewedUrl = "$root/employers/{$renewed->id}";
        $newFingerprint = $this->actingAs($owner)->postJson($renewedUrl.'/review', [
            'entity' => $entity->id, 'reviewer_id' => $reviewerMember->id, 'assessment_date' => '2026-06-10',
            'source_revision' => 'DOC-EXAMPLE-3', 'basis' => 'employment_relationship', 'rounding_mode' => 'none',
        ])->assertCreated()->json('review.fingerprint');
        $this->actingAs($reviewer)->postJson($renewedUrl.'/review/decision', [
            'entity' => $entity->id, 'fingerprint' => $newFingerprint, 'decision' => 'approved',
        ])->assertOk();
        $this->postJson($renewedUrl.'/internal-use/activate', $activation)->assertCreated();
        $updatedContract = $term->refresh()->getRawOriginal();
        $this->postJson($estimate, $inputs)->assertCreated()->assertJsonPath('estimate.base', '9999999999999987.9988')
            ->assertJsonPath('estimate.amount', '1234559999999998.5184');
        $this->assertSame($updatedContract, $term->refresh()->getRawOriginal());

        $sibling = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Fictional next employer', 'legal_form' => 'SARL', 'country' => $entity->country]);
        $this->actingAs($owner)->postJson($root.'/employers', [
            'entity' => $sibling->id, 'contract_id' => $term->id, 'provenance' => 'unverified',
            'source_reference' => 'Restricted fictional transfer', 'effective_from' => '2026-06-20',
        ])->assertCreated();
        $this->actingAs($reviewer)->postJson($estimate, array_replace($inputs, ['assessment_date' => '2026-06-20']))
            ->assertUnprocessable()->assertJsonValidationErrors('contract_id');
        $this->getJson($estimate.'?entity='.$sibling->id)->assertOk()->assertJsonCount(0, 'estimates');

        // Changes to the current calendar do not refile old estimates.
        DB::table('legal_entities')->where('id', $entity->id)->update(['fiscal_year_start_month' => 1]);
        $this->getJson($estimate.'?entity='.$entity->id.'&fiscal_year_starts_on=2026-01-01')->assertOk()->assertJsonCount(0, 'estimates');
        config(['payroll-estimates.reviewed_draft_estimates' => false]);
        $this->postJson($renewedUrl.'/internal-use/revoke', ['entity' => $entity->id])->assertOk();
        $this->postJson($estimate, $inputs)->assertConflict()->assertJsonPath('reason', 'disabled');
        config(['payroll-estimates.reviewed_draft_estimates' => true]);
        $this->postJson($estimate, $inputs)->assertUnprocessable()->assertJsonValidationErrors('contract_id');
        $this->getJson($discovery)->assertOk()->assertJsonPath('contracts.0.state', 'history_only')
            ->assertJsonPath('contracts.0.hasHistory', true);
        $this->getJson($estimate.'?entity='.$entity->id.'&fiscal_year_starts_on=2025-07-01')->assertOk()
            ->assertJsonCount(2, 'estimates')->assertJsonPath('estimates.1.amount', '12.3608')->assertDontSee('PRIVATE-STAFF');
        $this->actingAs($owner)->post("/work/{$org->slug}/access/entities/{$sibling->id}/primary")->assertRedirect();
        $this->post("/work/{$org->slug}/access/entities/{$entity->id}/archive")->assertRedirect();
        $this->assertDatabaseHas('legal_entities', ['id' => $entity->id, 'status' => 'archived']);
        $this->actingAs($reviewer)->postJson($estimate, $inputs)->assertUnprocessable()->assertJsonValidationErrors('entity');
        $this->postJson("$root/parameters/{$parameter->id}/internal-use/activate", $activation)->assertUnprocessable()->assertJsonValidationErrors('entity');
        $this->postJson("$root/parameters/{$parameter->id}/internal-use/revoke", ['entity' => $entity->id])->assertOk();
        $this->getJson($estimate.'?entity='.$entity->id)->assertOk()->assertJsonCount(2, 'estimates');
        $this->assertSame($updatedContract, $term->refresh()->getRawOriginal());
        $this->assertSame($payRuns, DB::table('pay_runs')->count());
        $this->assertSame($payslips, DB::table('payslips')->count());
        $this->assertSame($journal, DB::table('journal_entries')->count());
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
