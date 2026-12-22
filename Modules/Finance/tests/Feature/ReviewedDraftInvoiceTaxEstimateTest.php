<?php

namespace Modules\Finance\Tests\Feature;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Delivery\Actions\CreateProject;
use Modules\Finance\Actions\SaveInvoiceDraft;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\InvoiceTaxPolicyVersion;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Sales\Actions\CreateAccount;
use Tests\TestCase;

final class ReviewedDraftInvoiceTaxEstimateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10));
    }

    public function test_reviewed_configuration_has_no_usable_rule_by_default_and_can_be_disabled(): void
    {
        [$owner, $org, $actor, $entity] = $this->fixture();
        $policy = $this->tax($org, $entity, $actor);
        $url = "/work/{$org->slug}/finance/tax-estimate-policies/{$policy->id}/internal-use";
        $payload = ['entity' => $entity->id, 'starts_on' => '2026-06-10', 'ends_on' => '2026-06-30'];
        $this->actingAs($owner)->getJson($url.'?entity='.$entity->id)
            ->assertOk()->assertJsonPath('canActivate', false)->assertJsonPath('activation', null);

        if (DB::getDriverName() === 'pgsql') {
            $this->postJson($url.'/activate', $payload)->assertUnprocessable()->assertJsonValidationErrors('review');
        } else {
            $this->postJson($url.'/activate', $payload)->assertConflict()->assertJsonPath('reason', 'requires_postgresql');
        }

        config(['finance-estimates.reviewed_draft_tax_estimates' => false]);
        $this->postJson($url.'/activate', $payload)->assertConflict()->assertJsonPath('reason', 'disabled');
        config(['finance-estimates.reviewed_draft_tax_estimates' => 'true']);
        $this->postJson($url.'/activate', $payload)->assertConflict()->assertJsonPath('reason', 'disabled');
        $this->assertDatabaseCount('reviewed_invoice_tax_activations', 0);
    }

    public function test_postgres_protected_prospective_activation_and_internal_estimation_preserve_invoice_and_history(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact activated evidence requires PostgreSQL.');
        }

        [$owner, $org, $actor, $entity] = $this->fixture();
        [$author, $authorMember] = $this->member($org, $actor, 'executive_director');
        [$reviewer, $reviewerMember] = $this->member($org, $actor, 'executive_director');
        [$finance] = $this->member($org, $actor, 'finance_officer');
        [$viewer] = $this->member($org, $actor, 'member');
        $invoice = $this->invoice($org, $actor, $entity);
        DB::table('legal_entities')->where('id', $entity->id)->update(['fiscal_year_start_month' => 7]);
        DB::table('entity_accounting_year_windows')->insert([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'starts_on' => '2026-01-01',
            'ends_on' => '2026-06-30', 'start_month' => 7, 'confirmed_by' => $actor->id, 'confirmed_at' => now(),
        ]);
        $policy = $this->tax($org, $entity, $authorMember, to: '2026-07-31');
        $base = "/work/{$org->slug}/finance";
        $review = $base."/tax-estimate-policies/{$policy->id}/review";
        $internal = $base."/tax-estimate-policies/{$policy->id}/internal-use";
        $history = $base."/invoices/{$invoice->id}/reviewed-tax-estimates";
        $activation = ['entity' => $entity->id, 'starts_on' => '2026-06-10', 'ends_on' => '2026-06-25'];
        $estimate = ['entity' => $entity->id, 'treatment' => 'taxable', 'assessment_date' => '2026-06-10'];
        $invoiceBefore = $invoice->refresh()->getAttributes();
        $linesBefore = $invoice->lines()->get()->map->getAttributes()->all();
        $ledgerBefore = DB::table('journal_entries')->count();
        $paymentsBefore = DB::table('payments')->count();
        $this->production();

        $this->actingAs($finance)->postJson($internal.'/activate', $activation)->assertForbidden();
        $this->actingAs($viewer)->getJson($history.'?entity='.$entity->id)->assertForbidden();
        $this->actingAs($reviewer)->postJson($internal.'/activate', $activation)->assertUnprocessable()->assertJsonValidationErrors('review');
        $fingerprint = $this->actingAs($owner)->postJson($review, [
            'entity' => $entity->id, 'reviewer_id' => $reviewerMember->id, 'assessment_date' => '2026-06-10',
            'source_revision' => 'Fictional internal citation', 'basis' => 'exclusive_net', 'rounding_mode' => 'half_even', 'rounding_scale' => 4,
        ])->assertCreated()->json('review.fingerprint');
        $this->actingAs($reviewer)->postJson($review.'/decision', [
            'entity' => $entity->id, 'fingerprint' => $fingerprint, 'decision' => 'approved',
        ])->assertOk();
        $this->actingAs($author)->postJson($internal.'/activate', $activation)->assertUnprocessable()->assertJsonValidationErrors('review');
        $this->actingAs($owner)->postJson($internal.'/activate', $activation)->assertUnprocessable()->assertJsonValidationErrors('review');
        $this->actingAs($reviewer)->postJson($internal.'/activate', array_replace($activation, ['starts_on' => '2026-06-09']))
            ->assertUnprocessable()->assertJsonValidationErrors('starts_on');
        $this->postJson($internal.'/activate', array_replace($activation, ['ends_on' => '2026-08-01']))
            ->assertUnprocessable()->assertJsonValidationErrors('starts_on');
        $this->postJson($internal.'/activate', array_replace($activation, ['ends_on' => '2026-07-01']))
            ->assertUnprocessable()->assertJsonValidationErrors('ends_on');

        DB::table('invoice_tax_policy_versions')->where('id', $policy->id)->update(['source_reference' => 'Fictional drift']);
        $this->postJson($internal.'/activate', $activation)->assertUnprocessable()->assertJsonValidationErrors('review');
        DB::table('invoice_tax_policy_versions')->where('id', $policy->id)->update(['source_reference' => $policy->source_reference]);
        $this->getJson($internal.'?entity='.$entity->id)->assertOk()->assertJsonPath('canActivate', true)
            ->assertJsonPath('fiscalYear.start', '2026-01-01')->assertJsonPath('fiscalYear.end', '2026-06-30');
        $this->getJson($internal.'?entity='.$entity->id.'&calendar_date=2025-12-31')->assertOk()->assertJsonPath('fiscalYear', null);
        $this->postJson($internal.'/activate', $activation)->assertCreated()->assertJsonPath('activation.revokedAt', null)
            ->assertJsonPath('activation.fiscalYearStartsOn', '2026-01-01')->assertJsonPath('activation.fiscalYearEndsOn', '2026-06-30');
        $this->postJson($internal.'/activate', $activation)->assertUnprocessable()->assertJsonValidationErrors('review');
        $this->actingAs($finance)->postJson($history, array_replace($estimate, ['assessment_date' => '2026-06-09']))
            ->assertUnprocessable()->assertJsonValidationErrors('policy');

        $response = $this->postJson($history, $estimate)->assertCreated()->assertJsonPath('internalDraftOnly', true)
            ->assertJsonPath('estimate.net', '100.1234')->assertJsonPath('estimate.estimatedTax', '17.1445')
            ->assertJsonPath('estimate.gross', '117.2679')->assertJsonPath('estimate.calculationBasis.rounding_mode', 'half_even')
            ->assertJsonPath('estimate.calculationBasis.review_fingerprint', $fingerprint);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        DB::table('legal_entities')->where('id', $entity->id)->update(['fiscal_year_start_month' => 1]);
        $this->getJson($history.'?entity='.$entity->id.'&fiscal_year_starts_on=2026-01-01')
            ->assertOk()->assertJsonCount(1, 'estimates')->assertJsonPath('estimates.0.fiscalYearEndsOn', '2026-06-30');
        $this->getJson($history.'?entity='.$entity->id.'&fiscal_year_starts_on=2025-07-01')
            ->assertOk()->assertJsonCount(0, 'estimates');

        $this->getJson($history.'?entity='.$entity->id.'&calendar_date=2026-06-10')->assertOk()
            ->assertJsonPath('fiscalYear.end', '2026-06-30')->assertJsonMissingPath('estimates');

        DB::table('invoice_tax_policy_versions')->where('id', $policy->id)->update(['source_reference' => 'Fictional drift after activation']);
        $this->postJson($history, $estimate)->assertUnprocessable()->assertJsonValidationErrors('policy');
        DB::table('invoice_tax_policy_versions')->where('id', $policy->id)->update(['source_reference' => $policy->source_reference]);
        $this->postJson($history, array_replace($estimate, ['assessment_date' => '2026-06-26']))
            ->assertUnprocessable()->assertJsonValidationErrors('policy');
        $this->tax($org, $entity, $authorMember, '2026-06-20', '2026-06-21');
        $this->postJson($history, array_replace($estimate, ['assessment_date' => '2026-06-20']))
            ->assertUnprocessable()->assertJsonValidationErrors('policy');
        $this->travelTo(now()->setDate(2026, 6, 13));

        $sibling = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Fictional sibling', 'legal_form' => 'SARL', 'country' => $entity->country]);
        $this->getJson($history.'?entity='.$sibling->id)->assertNotFound();
        $this->actingAs($reviewer)->postJson($internal.'/revoke', ['entity' => $sibling->id])->assertNotFound();
        config(['finance-estimates.reviewed_draft_tax_estimates' => false]);
        $this->postJson($internal.'/revoke', ['entity' => $entity->id])->assertOk();
        $this->postJson($internal.'/revoke', ['entity' => $entity->id])->assertOk();
        $this->assertDatabaseCount('reviewed_invoice_tax_revocations', 1);
        $this->actingAs($finance)->getJson($history.'?entity='.$entity->id)->assertOk()
            ->assertJsonPath('reason', 'disabled')->assertJsonCount(1, 'estimates')->assertJsonPath('estimates.0.estimatedTax', '17.1445');
        config(['finance-estimates.reviewed_draft_tax_estimates' => true]);
        $this->postJson($history, $estimate)->assertUnprocessable()->assertJsonValidationErrors('policy');
        $this->assertDatabaseMissing('reviewed_invoice_tax_estimates', ['assessment_date' => '2026-06-13']);
        $audit = DB::table('audit_events')->where('action', 'finance.reviewed_tax_estimate.recorded')->sole();
        $this->assertStringNotContainsString('Fictional', (string) $audit->changes);
        $this->assertStringNotContainsString('17.1445', (string) $audit->changes);
        $this->assertSame($invoiceBefore, $invoice->refresh()->getAttributes());
        $this->assertSame($linesBefore, $invoice->lines()->get()->map->getAttributes()->all());
        $this->assertSame($ledgerBefore, DB::table('journal_entries')->count());
        $this->assertSame($paymentsBefore, DB::table('payments')->count());
        $this->assertDatabaseCount('invoice_tax_estimates', 0);
        $this->assertDatabaseCount('reviewed_invoice_tax_estimates', 1);
    }

    public function test_postgres_archived_legal_entity_cannot_activate_or_calculate_but_keeps_history_and_can_revoke(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact activated evidence requires PostgreSQL.');
        }

        [$owner, $org, $actor, $primary] = $this->fixture();
        $sibling = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Fictional entity to archive', 'legal_form' => 'SARL', 'country' => $primary->country]);
        $entity = app(LegalEntities::class)->find($org->id, $sibling->id);
        $this->assertInstanceOf(LegalEntitySummary::class, $entity);
        [, $authorMember] = $this->member($org, $actor, 'executive_director');
        [$reviewer, $reviewerMember] = $this->member($org, $actor, 'executive_director');
        $invoice = $this->invoice($org, $actor, $entity);
        $policy = $this->tax($org, $entity, $authorMember);
        $otherPolicy = $this->tax($org, $entity, $authorMember, '2026-05-01');
        $base = "/work/{$org->slug}/finance";
        $history = $base."/invoices/{$invoice->id}/reviewed-tax-estimates";
        $activation = ['entity' => $entity->id, 'starts_on' => '2026-06-10', 'ends_on' => '2026-06-25'];
        $estimate = ['entity' => $entity->id, 'treatment' => 'taxable', 'assessment_date' => '2026-06-10'];
        $this->production();

        foreach ([$policy, $otherPolicy] as $version) {
            $review = $base."/tax-estimate-policies/{$version->id}/review";
            $fingerprint = $this->actingAs($owner)->postJson($review, [
                'entity' => $entity->id, 'reviewer_id' => $reviewerMember->id, 'assessment_date' => '2026-06-10',
                'source_revision' => 'Fictional internal citation', 'basis' => 'exclusive_net', 'rounding_mode' => 'half_even', 'rounding_scale' => 4,
            ])->assertCreated()->json('review.fingerprint');
            $this->actingAs($reviewer)->postJson($review.'/decision', [
                'entity' => $entity->id, 'fingerprint' => $fingerprint, 'decision' => 'approved',
            ])->assertOk();
        }

        $active = $base."/tax-estimate-policies/{$policy->id}/internal-use";
        $unactivated = $base."/tax-estimate-policies/{$otherPolicy->id}/internal-use";
        $this->postJson($active.'/activate', $activation)->assertCreated();
        $this->postJson($history, $estimate)->assertCreated()->assertJsonPath('estimate.estimatedTax', '17.1445');
        $this->getJson($unactivated.'?entity='.$entity->id)->assertOk()->assertJsonPath('canActivate', true);
        $this->actingAs($owner)->post("/work/{$org->slug}/access/entities/{$entity->id}/archive")->assertRedirect();
        $this->assertDatabaseHas('legal_entities', ['id' => $entity->id, 'status' => 'archived']);

        $this->actingAs($reviewer)->getJson($unactivated.'?entity='.$entity->id)->assertOk()->assertJsonPath('canActivate', false);
        $this->postJson($unactivated.'/activate', $activation)->assertUnprocessable()->assertJsonValidationErrors('entity');
        $this->postJson($history, $estimate)->assertUnprocessable()->assertJsonValidationErrors('entity');
        $this->getJson($history.'?entity='.$entity->id)->assertOk()->assertJsonCount(1, 'estimates')
            ->assertJsonPath('estimates.0.estimatedTax', '17.1445');
        $this->postJson($active.'/revoke', ['entity' => $entity->id])->assertOk();
        $this->assertDatabaseCount('reviewed_invoice_tax_activations', 1);
        $this->assertDatabaseCount('reviewed_invoice_tax_revocations', 1);
        $this->assertDatabaseCount('reviewed_invoice_tax_estimates', 1);
    }

    private function production(): void
    {
        config(['app.env' => 'production', 'finance-estimates.reviewed_draft_tax_estimates' => true]);
        $this->app->instance('env', 'production');
        $this->withSession(['_token' => 'fictional-csrf'])->withHeader('X-CSRF-TOKEN', 'fictional-csrf');
    }

    /** @return array{User, Organization, Membership, LegalEntitySummary} */
    private function fixture(): array
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Fictional internal estimate', 'reviewed-internal-tax');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $entity = app(LegalEntities::class)->primary($org->id);
        $this->assertInstanceOf(LegalEntitySummary::class, $entity);

        return [$owner, $org, $actor, $entity];
    }

    /** @return array{User, Membership} */
    private function member(Organization $org, Membership $admin, string $role): array
    {
        $user = User::factory()->create();

        return [$user, app(OrganizationProvisioning::class)->addMember($org, $user, $user->name, $role, $admin)];
    }

    private function tax(Organization $org, LegalEntitySummary $entity, Membership $author, string $from = '2026-06-01', string $to = '2026-06-30'): InvoiceTaxPolicyVersion
    {
        return InvoiceTaxPolicyVersion::query()->create([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'recorded_by' => $author->id,
            'treatment' => 'taxable', 'rate' => '17.1234', 'provenance' => 'unverified',
            'source_reference' => 'Fictional fixture, not a legal reference',
            'effective_from' => $from, 'effective_to' => $to, 'recorded_at' => now(),
        ]);
    }

    private function invoice(Organization $org, Membership $actor, LegalEntitySummary $entity): Invoice
    {
        $account = app(CreateAccount::class)->handle($org, $actor, [
            'name' => 'Fictional client', 'kind' => 'public', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
        ]);
        $project = app(CreateProject::class)->handle($org, $actor, [
            'account_id' => $account->id, 'contract_id' => null, 'code' => 'TEST-REVIEW', 'name' => 'Fictional internal work',
            'manager_id' => $actor->id, 'status' => 'active', 'starts' => '2026-01-01', 'ends' => '2026-12-31', 'currency' => 'XOF',
        ]);

        return app(SaveInvoiceDraft::class)->handle($org, $actor, [
            'project_id' => $project->id, 'title' => 'Fictional draft', 'amount' => 100.1234, 'due' => '2026-06-20',
        ], null, $entity->id);
    }
}
