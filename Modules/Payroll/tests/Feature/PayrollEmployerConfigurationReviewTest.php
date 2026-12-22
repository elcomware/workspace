<?php

namespace Modules\Payroll\Tests\Feature;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\People\EmploymentTerm;
use App\Contracts\People\EmploymentTerms;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\CreateUnit;
use Modules\Access\Models\Location;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Payroll\Models\PayrollEstimateEmployer;
use Modules\Payroll\Services\PayrollReviewedVersions;
use Modules\People\Models\Employee;
use Modules\People\Models\EmploymentContract;
use Modules\People\Models\Position;
use Tests\TestCase;

final class PayrollEmployerConfigurationReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10));
    }

    public function test_employer_review_is_independent_and_does_not_copy_private_contract_or_citation(): void
    {
        [$owner, $org, $actor, $entity] = $this->fixture('reviewed-employer');
        $term = $this->term($org, $actor, 'PRIVATE-EMPL');
        $reviewer = User::factory()->create();
        $reviewerMember = app(OrganizationProvisioning::class)->addMember($org, $reviewer, $reviewer->name, 'executive_director', $actor);
        $employer = PayrollEstimateEmployer::query()->create([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'employment_contract_id' => $term->id,
            'provenance' => 'unverified', 'source_reference' => 'Restricted fictional reference',
            'effective_from' => '2026-06-01', 'effective_to' => '2026-06-30', 'recorded_at' => now(), 'recorded_by' => $actor->id,
        ]);
        $contract = app(EmploymentTerms::class)->find($org->id, $term->id);
        $this->assertInstanceOf(EmploymentTerm::class, $contract);
        $key = config('app.key');
        $projection = PayrollReviewedVersions::employer($employer, $contract);
        $this->assertNotNull($projection);
        $commitment = $projection->parameters['termCommitment'];
        $this->assertEquals($projection, PayrollReviewedVersions::employer($employer, clone $contract));
        config(['app.key' => 'base64:invalid']);
        $this->assertNull(PayrollReviewedVersions::employer(PayrollEstimateEmployer::query()->findOrFail($employer->id), $contract));
        config(['app.key' => 'base64:'.base64_encode(str_repeat('s', 32))]);
        $rotated = PayrollReviewedVersions::employer($employer, clone $contract);
        $this->assertNotNull($rotated);
        $this->assertNotSame($commitment, $rotated->parameters['termCommitment']);
        config(['app.key' => $key]);

        $url = "/work/{$org->slug}/payroll/estimate-setup/employers/{$employer->id}/review";
        $payload = ['entity' => $entity->id, 'reviewer_id' => $reviewerMember->id, 'assessment_date' => '2026-06-10',
            'source_revision' => 'DOC-EXAMPLE-1', 'basis' => 'employment_relationship', 'rounding_mode' => 'none'];
        $response = $this->actingAs($owner)->postJson($url, $payload)->assertCreated()
            ->assertJsonPath('review.state', 'pending')->assertJsonMissingPath('review.snapshot.version.author')
            ->assertDontSee('Restricted fictional reference')->assertDontSee('PRIVATE-EMPL')->assertDontSee('100.1234');
        $fingerprint = $response->json('review.fingerprint');
        $this->postJson($url.'/decision', ['entity' => $entity->id, 'fingerprint' => $fingerprint, 'decision' => 'approved'])->assertNotFound();
        $this->actingAs($reviewer)->get("/work/{$org->slug}/access")->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->missing('approvals.0.configurationReview')->where('approvals.0.steps.0.can_decide', false),
        );
        $this->actingAs($reviewer)->postJson($url.'/decision', ['entity' => $entity->id, 'fingerprint' => $fingerprint, 'decision' => 'approved'])
            ->assertOk()->assertJsonPath('review.state', 'approved');
        $employer->update(['source_reference' => 'Restricted altered source']);
        $this->getJson($url.'?entity='.$entity->id)->assertOk()->assertJsonPath('review.state', 'stale');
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
