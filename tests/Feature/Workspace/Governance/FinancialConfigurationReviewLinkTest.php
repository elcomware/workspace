<?php

namespace Tests\Feature\Workspace\Governance;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Models\ApprovalRequest;
use Modules\Finance\Models\InvoiceTaxPolicyVersion;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Payroll\Models\PayrollEstimateParameterVersion;
use Tests\TestCase;

final class FinancialConfigurationReviewLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_projects_only_visible_protected_targets_and_opens_exact_older_versions(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10)->startOfDay());
        $directory = app(OrganizationProvisioning::class);
        $owner = User::factory()->create();
        $org = $directory->bootstrap($owner, 'Fictional review links', 'review-link-tenant');
        $ownerMember = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        $requester = User::factory()->create();
        $reviewer = User::factory()->create();
        $unrelated = User::factory()->create();
        $directory->addMember($org, $requester, 'Fictional requester', 'finance_officer', $ownerMember);
        $reviewerMember = $directory->addMember($org, $reviewer, 'Fictional reviewer', 'executive_director', $ownerMember);
        $directory->addMember($org, $unrelated, 'Fictional nonparticipant', 'finance_officer', $ownerMember);
        $foreign = User::factory()->create();
        $other = $directory->bootstrap($foreign, 'Other review link tenant', 'review-link-other');
        $entity = app(LegalEntities::class)->primary($org->id);
        $this->assertInstanceOf(LegalEntitySummary::class, $entity);

        $record = [
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'recorded_by' => $ownerMember->id,
            'source_reference' => 'Fictional private fixture reference', 'provenance' => 'unverified',
            'effective_from' => '2026-06-01', 'effective_to' => '2026-06-30', 'recorded_at' => now(),
        ];
        $taxData = $record + ['treatment' => 'taxable', 'rate' => '13.1234'];
        $payData = $record + ['code' => 'fictional', 'label' => 'Fictional parameter', 'method' => 'percent_of_base', 'value' => '7.5432', 'currency' => $entity->currency];
        $tax = InvoiceTaxPolicyVersion::query()->create($taxData);
        $payroll = PayrollEstimateParameterVersion::query()->create($payData);
        DB::table('invoice_tax_policy_versions')->insert(array_fill(0, 101, array_replace($taxData, ['effective_from' => '2026-06-02'])));
        DB::table('payroll_estimate_parameter_versions')->insert(array_fill(0, 101, array_replace($payData, ['effective_from' => '2026-06-02'])));
        $route = "/work/{$org->slug}";
        $taxUrl = "/finance/tax-estimate-policies/{$tax->id}/review";
        $payUrl = "/payroll/estimate-setup/parameters/{$payroll->id}/review";
        $assessment = ['entity' => $entity->id, 'assessment_date' => '2026-06-10', 'source_revision' => 'Fictional internal edition', 'rounding_mode' => 'none', 'reviewer_id' => $reviewerMember->id];
        $this->actingAs($requester)->postJson($route.$taxUrl, $assessment + ['basis' => 'exclusive_net'])->assertCreated();
        $this->actingAs($owner)->postJson($route.$payUrl, $assessment + ['basis' => 'contractual_base'])->assertCreated();

        $sought = ['kind' => 'tax', 'entityId' => $entity->id, 'versionId' => $tax->id];
        $soughtPayroll = ['kind' => 'payroll', 'entityId' => $entity->id, 'versionId' => $payroll->id];
        $assertLinks = static fn (AssertableInertia $page) => $page->has('approvals', 2)
            ->where('approvals.0.configurationReview', $soughtPayroll)
            ->where('approvals.1.configurationReview', $sought)
            ->where('approvals.0.steps.0.can_decide', false)->where('approvals.1.steps.0.can_decide', false)
            ->missing('approvals.0.fingerprint')->missing('approvals.0.configurationReview.fingerprint');
        foreach ([$reviewer, $owner] as $authorized) {
            $this->actingAs($authorized)->get($route.'/access?tab=access')->assertOk()->assertInertia($assertLinks)
                ->assertDontSee('Fictional internal edition');
        }

        $this->actingAs($requester)->get($route.'/access?tab=access')->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->has('approvals', 1)
                ->where('approvals.0.configurationReview', $sought)
                ->where('approvals.0.steps.0.can_decide', false),
        )->assertDontSee('Fictional internal edition');

        $recentTax = $this->actingAs($reviewer)->getJson($route.'/finance/tax-estimate-policies?entity='.$entity->id)
            ->assertOk()->assertJsonCount(100, 'versions')->json('versions');
        $recentPayroll = $this->getJson($route.'/payroll/estimate-setup?entity='.$entity->id)
            ->assertOk()->assertJsonCount(100, 'versions')->json('versions');
        $this->assertIsArray($recentTax);
        $this->assertIsArray($recentPayroll);
        $this->assertNotContains($tax->id, array_column($recentTax, 'id'));
        $this->assertNotContains($payroll->id, array_column($recentPayroll, 'id'));
        $this->getJson($route.$taxUrl.'?entity='.$entity->id)->assertOk()->assertJsonPath('review.snapshot.version.id', $tax->id)
            ->assertJsonPath('review.canDecide', true)->assertJsonPath('productionEstimateEnabled', false);
        $this->getJson($route.$payUrl.'?entity='.$entity->id)->assertOk()->assertJsonPath('review.snapshot.version.id', $payroll->id)
            ->assertJsonPath('review.canDecide', true)->assertJsonPath('productionEstimateEnabled', false);

        $this->actingAs($unrelated)->get($route.'/access?tab=access')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('approvals', 0));
        $this->actingAs($foreign)->get('/work/'.$other->slug.'/access?tab=access')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('approvals', 0));
        $this->getJson('/work/'.$other->slug.$taxUrl.'?entity='.$entity->id)->assertNotFound();

        // Protected rows with a mismatched binding must not project a different target.
        ApprovalRequest::query()->where('organization_id', $org->id)->latest('id')->firstOrFail()
            ->forceFill(['protected_binding' => str_repeat('0', 64)])->save();
        $this->actingAs($owner)->get($route.'/access?tab=access')->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->missing('approvals.0.configurationReview')->where('approvals.1.configurationReview', $sought),
        );

        $reviewerMember->forceFill(['status' => 'suspended'])->save();
        $this->actingAs($reviewer)->getJson($route.$taxUrl.'?entity='.$entity->id)->assertNotFound();
        $this->get($route.'/access?tab=access')->assertNotFound();
    }
}
