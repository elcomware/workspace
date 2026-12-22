<?php

namespace Tests\Feature\Workspace\Governance;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Access\Actions\CreateUnit;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\ApprovalRequest;
use Modules\Access\Models\AuditEvent;
use Modules\Access\Models\Role;
use Modules\Finance\Models\InvoiceTaxPolicyVersion;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Payroll\Models\PayrollEstimateParameterVersion;
use Tests\TestCase;

final class FinancialConfigurationReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10));
    }

    public function test_tax_review_binds_exact_version_to_independent_access_decision_without_generic_bypass(): void
    {
        [$owner, $org, $requester, $entity] = $this->fixture('tax-review-evidence');
        [$author, $authorMember] = $this->member($org, $requester, 'executive_director');
        [$reviewer, $reviewerMember] = $this->member($org, $requester, 'executive_director');
        [, $finance] = $this->member($org, $requester, 'finance_officer');
        $policy = $this->tax($org, $entity, $authorMember);
        $url = "/work/{$org->slug}/finance/tax-estimate-policies/{$policy->id}/review";
        $data = $this->assessment($entity->id, $reviewerMember->id, 'exclusive_net');

        $this->actingAs($owner)->postJson($url, array_replace($data, ['reviewer_id' => $authorMember->id]))->assertUnprocessable()->assertJsonValidationErrors('reviewer_id');
        $this->postJson($url, array_replace($data, ['reviewer_id' => $requester->id]))->assertUnprocessable()->assertJsonValidationErrors('reviewer_id');
        $this->postJson($url, array_replace($data, ['reviewer_id' => $finance->id]))->assertUnprocessable()->assertJsonValidationErrors('reviewer_id');
        $this->postJson($url, array_replace($data, ['assessment_date' => '2026-07-01']))->assertUnprocessable()->assertJsonValidationErrors('assessment_date');
        $this->postJson($url, array_replace($data, ['rounding_scale' => 2]))->assertUnprocessable()->assertJsonValidationErrors('rounding_scale');
        $this->postJson($url, array_replace($data, ['source_revision' => 'https://example.org/test?private=1']))->assertUnprocessable()->assertJsonValidationErrors('source_revision');
        $this->assertSame(0, ApprovalRequest::count());

        $created = $this->postJson($url, $data)->assertCreated()->assertJsonPath('review.state', 'pending')
            ->assertJsonPath('review.snapshot.version.parameters.rate', '17.1234')->assertJsonMissingPath('review.snapshot.version.author')
            ->assertJsonPath('productionEstimateEnabled', false);
        $hash = $created->json('review.fingerprint');
        $this->assertIsString($hash);
        $request = ApprovalRequest::query()->sole();
        $step = $request->steps()->sole();
        $this->assertSame($author->id, $request->protected_author_user_id);
        $this->assertSame($hash, $request->protected_binding);
        $this->assertSame($reviewerMember->id, $step->approver_id);
        $this->assertSame($requester->id, $request->requested_by);
        $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('review');
        $this->postJson($url.'/decision', ['entity' => $entity->id, 'fingerprint' => $hash, 'decision' => 'approved'])->assertNotFound();

        $this->actingAs($reviewer)->get("/work/{$org->slug}/access")->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->where('approvals.0.steps.0.can_decide', false)->where('approvals.0.status', 'pending'),
        )->assertDontSee('Fictional Version Citation');
        $this->postJson("/work/{$org->slug}/access/approvals/{$request->id}/steps/{$step->id}/decide", ['decision' => 'approved'])->assertNotFound();
        $this->postJson($url.'/decision', ['entity' => $entity->id, 'fingerprint' => str_repeat('b', 64), 'decision' => 'approved'])
            ->assertUnprocessable()->assertJsonValidationErrors('review');

        $unrelated = ApprovalRequest::query()->create([
            'organization_id' => $org->id, 'requested_by' => $requester->id, 'requested_at' => now(),
            'subject' => 'Unrelated fictional approval', 'status' => 'approved',
        ]);
        // Corrupt only the synthetic link: an ordinary approval cannot stand in for the bound Access decision.
        $linked = DB::table('invoice_tax_estimate_reviews')->where('organization_id', $org->id)->where('version_id', $policy->id);
        $linked->update(['approval_id' => $unrelated->id]);
        $this->getJson($url.'?entity='.$entity->id)->assertOk()->assertJsonPath('review.state', 'unavailable')
            ->assertJsonPath('review.canDecide', false);
        $this->postJson($url.'/decision', ['entity' => $entity->id, 'fingerprint' => $hash, 'decision' => 'approved'])->assertNotFound();
        $linked->update(['approval_id' => $request->id]);

        DB::table('invoice_tax_policy_versions')->where('id', $policy->id)->update(['source_reference' => 'Fictional altered source']);
        $this->getJson($url.'?entity='.$entity->id)->assertOk()->assertJsonPath('review.state', 'stale')->assertJsonPath('review.canDecide', false);
        $this->postJson($url.'/decision', ['entity' => $entity->id, 'fingerprint' => $hash, 'decision' => 'approved'])
            ->assertUnprocessable()->assertJsonValidationErrors('review');
        $this->assertSame('pending', $step->refresh()->decision);

        DB::table('invoice_tax_policy_versions')->where('id', $policy->id)->update(['source_reference' => $policy->source_reference]);
        $response = $this->postJson($url.'/decision', ['entity' => $entity->id, 'fingerprint' => $hash, 'decision' => 'approved'])
            ->assertOk()->assertJsonPath('review.state', 'approved')->assertJsonPath('review.decidedAt', now()->toIso8601String())
            ->assertJsonPath('productionEstimateEnabled', false);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('approved', $step->refresh()->decision);
        $this->assertSame('unverified', $policy->refresh()->provenance);
        $audit = AuditEvent::query()->where('action', 'approval.step_decided')->sole();
        $this->assertSame($reviewerMember->id, $audit->actor_id);
        $this->assertStringNotContainsString($policy->source_reference, json_encode($audit->changes, JSON_THROW_ON_ERROR));
        $this->assertSame(0, DB::table('invoices')->count());
        $this->assertSame(0, DB::table('journal_entries')->count());
    }

    public function test_payroll_review_is_scope_safe_and_never_approves_synthetic_or_stale_reviewer(): void
    {
        [$owner, $org, $actor, $entity] = $this->fixture('payreview-evidence');
        [, $otherOrg, $otherActor, $foreign] = $this->fixture('payreview-other');
        [$reviewer, $reviewerMember] = $this->member($org, $actor, 'executive_director');
        $sibling = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Sibling', 'legal_form' => 'SARL', 'country' => $entity->country]);
        $real = $this->payroll($org, $actor, $entity, 'unverified');
        $synthetic = $this->payroll($org, $actor, $entity, 'synthetic');
        $otherVersion = $this->payroll($otherOrg, $otherActor, $foreign, 'unverified');
        $base = "/work/{$org->slug}/payroll/estimate-setup/parameters";
        $url = $base.'/'.$real->id.'/review';
        $data = $this->assessment($entity->id, $reviewerMember->id, 'contractual_base');
        $this->actingAs($owner)->postJson($base.'/'.$synthetic->id.'/review', $data)->assertUnprocessable()->assertJsonValidationErrors('review');
        $this->postJson($base.'/'.$otherVersion->id.'/review', $data)->assertNotFound();
        $this->getJson($url.'?entity='.$sibling->id)->assertNotFound();
        $this->postJson($url, array_replace($data, ['basis' => 'exclusive_net']))->assertUnprocessable()->assertJsonValidationErrors('basis');
        $stored = $this->postJson($url, array_replace($data, ['rounding_mode' => 'half_even', 'rounding_scale' => 4]))
            ->assertCreated()->assertJsonPath('review.snapshot.assessment.rounding_scale', 4)->assertJsonPath('review.snapshot.version.parameters.method', 'percent_of_base');
        $hash = $stored->json('review.fingerprint');
        $this->assertIsString($hash);
        $approval = ApprovalRequest::query()->sole();
        DB::table('role_assignments')->where('organization_id', $org->id)->where('member_id', $reviewerMember->id)->delete();
        $this->actingAs($reviewer)->postJson($url.'/decision', ['entity' => $entity->id, 'fingerprint' => $hash, 'decision' => 'approved'])->assertForbidden();
        $this->assertSame('pending', $approval->refresh()->status);
        $this->assertSame(0, AuditEvent::query()->where('action', 'approval.step_decided')->count());
        $this->assertSame(0, DB::table('pay_runs')->count());
        $this->assertSame(0, DB::table('payslips')->count());
        $this->assertSame(0, DB::table('pay_rules')->count());
    }

    public function test_picker_lists_only_current_independent_verified_organization_reviewers_and_hides_once_requested(): void
    {
        [$requester, $org, $actor, $entity] = $this->fixture('configuration-reviewer-picker');
        [, , , $foreign] = $this->fixture('foreign-configuration-picker');
        [, $author] = $this->member($org, $actor, 'executive_director');
        [$independent, $reviewer] = $this->member($org, $actor, 'executive_director');
        [, $revoked] = $this->member($org, $actor, 'executive_director');
        DB::table('role_assignments')->where('organization_id', $org->id)->where('member_id', $revoked->id)->delete();
        [$unverified] = $this->member($org, $actor, 'executive_director');
        User::query()->whereKey($unverified->id)->update(['email_verified_at' => null]);
        [, $unitReviewer] = $this->member($org, $actor, 'member');
        $unit = app(CreateUnit::class)->handle($org, $actor, ['code' => 'REV', 'name' => 'Fictional delegated unit']);
        $role = Role::query()->where('organization_id', $org->id)->where('code', 'executive_director')->firstOrFail();
        app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $unitReviewer->id, 'role_id' => $role->id, 'unit_id' => $unit->id]);
        [, $suspended] = $this->member($org, $actor, 'executive_director');
        Membership::query()->whereKey($suspended->id)->update(['status' => 'suspended']);

        $policy = $this->tax($org, $entity, $author);
        $url = "/work/{$org->slug}/finance/tax-estimate-policies/{$policy->id}/review";

        $this->actingAs($requester)->getJson($url.'?entity='.$entity->id)->assertOk()->assertJsonPath('canRequest', true)
            ->assertJsonPath('eligibleReviewers', [['id' => $reviewer->id, 'name' => $independent->name]])
            ->assertJsonMissingPath('eligibleReviewers.0.email');
        $this->getJson($url.'?entity='.$foreign->id)->assertNotFound();
        $this->postJson($url, $this->assessment($entity->id, $reviewer->id, 'exclusive_net'))->assertCreated()
            ->assertJsonPath('canRequest', false)->assertJsonPath('eligibleReviewers', []);
        $this->getJson($url.'?entity='.$entity->id)->assertOk()->assertJsonPath('eligibleReviewers', []);

        $synthetic = $this->payroll($org, $actor, $entity, 'synthetic');
        $this->getJson("/work/{$org->slug}/payroll/estimate-setup/parameters/{$synthetic->id}/review?entity={$entity->id}")
            ->assertOk()->assertJsonPath('canRequest', false)->assertJsonPath('eligibleReviewers', []);
    }

    /** @return array{User, Organization, Membership, LegalEntitySummary} */
    private function fixture(string $slug): array
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Fictional configuration review', $slug);
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $entity = app(LegalEntities::class)->primary($org->id);
        $this->assertInstanceOf(LegalEntitySummary::class, $entity);

        return [$owner, $org, $actor, $entity];
    }

    /** @return array{User, Membership} */
    private function member(Organization $org, Membership $admin, string $role): array
    {
        $user = User::factory()->create();
        $member = app(OrganizationProvisioning::class)->addMember($org, $user, $user->name, $role, $admin);

        return [$user, $member];
    }

    private function tax(Organization $org, LegalEntitySummary $entity, Membership $author): InvoiceTaxPolicyVersion
    {
        return InvoiceTaxPolicyVersion::query()->create([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'recorded_by' => $author->id, 'treatment' => 'taxable', 'rate' => '17.1234',
            'provenance' => 'unverified', 'source_reference' => 'Fictional app-workspace fixture', 'effective_from' => '2026-06-01',
            'effective_to' => '2026-06-30', 'recorded_at' => now(),
        ]);
    }

    private function payroll(Organization $org, Membership $actor, LegalEntitySummary $entity, string $provenance): PayrollEstimateParameterVersion
    {
        return PayrollEstimateParameterVersion::query()->create([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'recorded_by' => $actor->id,
            'code' => 'fictional', 'label' => 'Fictional contribution', 'method' => 'percent_of_base', 'value' => '12.3456', 'currency' => $entity->currency,
            'provenance' => $provenance, 'source_reference' => 'Fictional app-workspace fixture', 'effective_from' => '2026-06-01',
            'effective_to' => '2026-06-30', 'recorded_at' => now(),
        ]);
    }

    /** @return array<string,int|string|null> */
    private function assessment(int $entity, int $reviewer, string $basis): array
    {
        return ['entity' => $entity, 'reviewer_id' => $reviewer, 'assessment_date' => '2026-06-10',
            'source_revision' => 'Fictional Version Citation', 'basis' => $basis, 'rounding_mode' => 'none', 'rounding_scale' => null];
    }
}
