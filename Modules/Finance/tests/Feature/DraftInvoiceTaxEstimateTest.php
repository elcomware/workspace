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
use Modules\Access\Models\AuditEvent;
use Modules\Delivery\Actions\CreateProject;
use Modules\Finance\Actions\SaveInvoiceDraft;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\InvoiceTaxEstimate;
use Modules\Finance\Models\InvoiceTaxPolicyVersion;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Sales\Actions\CreateAccount;
use Tests\TestCase;

final class DraftInvoiceTaxEstimateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10));
    }

    public function test_effective_versions_and_separate_snapshot_preserve_actual_invoice_and_audit(): void
    {
        [$owner, $org, $actor, $entity] = $this->fixture('synthetic-tax-versions');
        $invoice = $this->invoice($org, $actor, $entity);
        $base = "/work/{$org->slug}/finance";
        $policies = $base.'/tax-estimate-policies?entity='.$entity->id;
        $endpoint = $base."/invoices/{$invoice->id}/tax-estimate?entity={$entity->id}";
        $body = ['treatment' => 'taxable', 'assessment_date' => '2026-06-10'];
        $this->actingAs($owner);

        $this->getJson($policies)->assertOk()->assertJsonPath('settings.taxable.state', 'unconfigured')->assertJsonPath('settings.taxable.policy', null);
        $this->getJson($endpoint)->assertOk()->assertJsonPath('state', 'missing');
        $this->postJson($endpoint, $body)->assertUnprocessable()->assertJsonValidationErrors('policy');
        $first = $this->postJson($policies, $this->policy('12.5000', '2026-05-01'))->assertCreated()->json('policy.id');
        $this->assertIsInt($first);
        $estimated = $this->postJson($endpoint, $body)->assertCreated()
            ->assertJsonPath('estimate.policyVersionId', $first)->assertJsonPath('estimate.currency', 'XOF')
            ->assertJsonPath('estimate.net', '100.1234')->assertJsonPath('estimate.tax', '12.5154')
            ->assertJsonPath('estimate.gross', '112.6388')->assertJsonPath('estimate.provenance', 'synthetic');
        $this->assertStringContainsString('no-store', (string) $estimated->headers->get('Cache-Control'));
        $firstEstimate = InvoiceTaxEstimate::query()->sole();
        $this->assertSame($actor->id, $firstEstimate->recorded_by);
        $this->assertSame('0.0000', $invoice->lines()->sole()->tax_rate);
        $this->getJson($endpoint)->assertOk()->assertJsonPath('state', 'recorded');

        $replacement = $this->postJson($policies, $this->policy('2.5000', '2026-06-01', '2026-06-15'))->assertCreated()->json('policy.id');
        $this->assertIsInt($replacement);
        $this->getJson($endpoint)->assertOk()->assertJsonPath('state', 'stale')->assertJsonPath('estimate.rate', '12.5000');
        $this->getJson($policies.'&assessment_date=2026-06-01')->assertOk()->assertJsonPath('settings.taxable.policy.id', $replacement);
        $this->getJson($policies.'&assessment_date=2026-06-15')->assertOk()->assertJsonPath('settings.taxable.policy.id', $replacement);
        $this->getJson($policies.'&assessment_date=2026-06-16')->assertOk()->assertJsonPath('settings.taxable.state', 'unconfigured');
        $this->postJson($endpoint, array_replace($body, ['assessment_date' => '2026-06-16']))->assertUnprocessable()->assertJsonValidationErrors('policy');

        // Same-day edit appends a higher revision. Estimates keep the exact earlier version data.
        $latest = $this->postJson($policies, $this->policy('3.1250', '2026-06-01', '2026-06-15'))->assertCreated()->json('policy.id');
        $this->assertIsInt($latest);
        $this->postJson($endpoint, $body)->assertCreated()->assertJsonPath('estimate.policyVersionId', $latest)
            ->assertJsonPath('estimate.rate', '3.1250')->assertJsonPath('estimate.tax', '3.1289');
        $this->assertSame('12.5154', $firstEstimate->refresh()->estimated_tax);
        $this->assertSame('12.5000', InvoiceTaxPolicyVersion::query()->findOrFail($first)->rate);
        $invoice->lines()->update(['unit_price' => '110.1234']);
        $this->getJson($endpoint)->assertOk()->assertJsonPath('state', 'stale')->assertJsonPath('estimate.net', '100.1234');
        $this->assertSame(2, InvoiceTaxEstimate::query()->count());
        $audit = AuditEvent::query()->where('action', 'finance.invoice_tax_estimate.recorded')->orderBy('id')->firstOrFail();
        $this->assertEquals(['entity_id' => $entity->id, 'invoice_id' => $invoice->id, 'policy_version_id' => $first], $audit->changes);

        // Existing synthetic test invoice issue path never reads the tax estimate.
        $this->post($base.'/invoices/issue?entity='.$entity->id, ['ids' => [$invoice->id]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('issued', $invoice->refresh()->status);
        $this->assertNull($invoice->entry_id);
        $this->assertSame('0.0000', $invoice->lines()->sole()->tax_rate);
        $this->getJson($endpoint)->assertOk()->assertJsonPath('state', 'not_draft')->assertJsonPath('estimate', null);
        $this->postJson($endpoint, $body)->assertUnprocessable()->assertJsonValidationErrors('invoice');
    }

    public function test_intentional_zero_is_explicit_and_production_never_persists_or_returns_synthetic_estimates(): void
    {
        [$owner, $org, $actor, $entity] = $this->fixture('synthetic-tax-zero');
        $invoice = $this->invoice($org, $actor, $entity);
        $base = "/work/{$org->slug}/finance";
        $policies = $base.'/tax-estimate-policies?entity='.$entity->id;
        $endpoint = $base."/invoices/{$invoice->id}/tax-estimate?entity={$entity->id}";
        $estimate = ['treatment' => 'exempt', 'assessment_date' => '2026-06-10'];
        $this->actingAs($owner);
        $this->postJson($policies, $this->policy('0', '2026-06-01'))->assertUnprocessable()->assertJsonValidationErrors('rate');
        $this->postJson($policies, $this->policy('1', '2026-06-01', treatment: 'exempt'))->assertUnprocessable()->assertJsonValidationErrors('rate');
        $this->postJson($policies, $this->policy('99.99999', '2026-06-01'))->assertUnprocessable()->assertJsonValidationErrors('rate');
        $this->postJson($policies, $this->policy('1', '2026-06-11', '2026-06-10'))->assertUnprocessable()->assertJsonValidationErrors('effective_to');
        $this->postJson($policies, array_replace($this->policy('1', '2026-06-01'), ['source_reference' => 'https://example.org/file?secret=1']))
            ->assertUnprocessable()->assertJsonValidationErrors('source_reference');
        $this->postJson($policies, $this->policy(null, '2026-06-01', treatment: 'exempt'))->assertCreated()
            ->assertJsonPath('policy.rate', '0.0000')->assertJsonPath('policy.treatment', 'exempt');
        $this->postJson($endpoint, $estimate)->assertCreated()->assertJsonPath('estimate.tax', '0.0000')->assertJsonPath('estimate.gross', '100.1234');

        // A production configuration must win even if the runtime reports a development environment.
        config(['app.env' => 'production']);
        $this->getJson($policies)->assertOk()->assertJsonPath('canEstimate', false)->assertJsonCount(0, 'versions');
        $this->postJson($endpoint, $estimate)->assertUnprocessable()->assertJsonValidationErrors('policy');
        $this->postJson($policies, $this->policy('3', '2026-06-01'))->assertUnprocessable()->assertJsonValidationErrors('provenance');

        // The inverse mismatch must also fail closed.
        config(['app.env' => 'testing']);
        $this->app->instance('env', 'production');
        $this->withSession(['_token' => 'synthetic-test-csrf'])->withHeader('X-CSRF-TOKEN', 'synthetic-test-csrf');
        $this->getJson($policies)->assertOk()->assertJsonPath('canEstimate', false)->assertJsonPath('canUseSynthetic', false)
            ->assertJsonPath('settings.exempt.state', 'unconfigured')->assertJsonCount(0, 'versions');
        $this->getJson($endpoint)->assertOk()->assertExactJson(['invoiceId' => $invoice->id, 'state' => 'disabled', 'estimate' => null]);
        $this->postJson($policies, $this->policy('3', '2026-06-01'))->assertUnprocessable()->assertJsonValidationErrors('provenance');
        $this->postJson($policies, array_replace($this->policy('3', '2026-06-01'), ['provenance' => 'verified']))
            ->assertUnprocessable()->assertJsonValidationErrors('provenance');
        $this->postJson($policies, array_replace($this->policy('3', '2026-06-01'), ['provenance' => 'unverified', 'source_reference' => 'Synthetic draft source for test']))
            ->assertCreated()->assertJsonPath('policy.provenance', 'unverified');
        $this->postJson($endpoint, ['treatment' => 'taxable', 'assessment_date' => '2026-06-10'])
            ->assertUnprocessable()->assertJsonValidationErrors('policy');
        $this->assertSame(2, InvoiceTaxPolicyVersion::count());
        $this->assertSame(1, InvoiceTaxEstimate::count());
    }

    public function test_tenant_and_entity_scope_and_management_authority(): void
    {
        [$owner, $org, $actor, $entity] = $this->fixture('synthetic-tax-scope');
        [, , , $foreign] = $this->fixture('synthetic-tax-foreign');
        $sibling = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Synthetic sibling', 'legal_form' => 'SARL', 'country' => $entity->country]);
        $member = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $member, 'Synthetic member', 'member', $actor);
        $invoice = $this->invoice($org, $actor, $entity);
        $base = "/work/{$org->slug}/finance";

        $this->actingAs($member)->getJson($base.'/tax-estimate-policies?entity='.$entity->id)->assertForbidden();
        $this->postJson($base."/invoices/{$invoice->id}/tax-estimate?entity={$entity->id}", ['treatment' => 'taxable', 'assessment_date' => '2026-06-10'])->assertForbidden();
        $this->actingAs($owner)->getJson($base.'/tax-estimate-policies?entity='.$foreign->id)->assertNotFound();
        $this->postJson($base.'/tax-estimate-policies?entity='.$foreign->id, $this->policy('1', '2026-06-01'))->assertNotFound();
        $this->getJson($base."/invoices/{$invoice->id}/tax-estimate?entity={$sibling->id}")->assertNotFound();
        $this->postJson($base."/invoices/{$invoice->id}/tax-estimate?entity={$sibling->id}", ['treatment' => 'taxable', 'assessment_date' => '2026-06-10'])->assertNotFound();
        $this->assertSame(0, InvoiceTaxPolicyVersion::count());
        $this->assertSame(0, InvoiceTaxEstimate::count());
    }

    public function test_postgres_large_estimate_keeps_both_money_and_rate_exact(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('SQLite rounds a large NUMERIC(20,4) persisted draft amount.');
        }

        [$owner, $org, $actor, $entity] = $this->fixture('synthetic-tax-exact');
        $invoice = $this->invoice($org, $actor, $entity);
        $invoice->lines()->update(['unit_price' => '1234567890123456.1234']);
        $base = "/work/{$org->slug}/finance";
        $this->actingAs($owner)->postJson($base.'/tax-estimate-policies?entity='.$entity->id, $this->policy('0.0001', '2026-06-01'))->assertCreated();
        $this->postJson($base."/invoices/{$invoice->id}/tax-estimate?entity={$entity->id}", ['treatment' => 'taxable', 'assessment_date' => '2026-06-10'])
            ->assertCreated()->assertJsonPath('estimate.net', '1234567890123456.1234')
            ->assertJsonPath('estimate.tax', '1234567890.1235')->assertJsonPath('estimate.gross', '1234569124691346.2469');
    }

    /** @return array{treatment:string, rate:?string, provenance:string, source_reference:string, effective_from:string, effective_to:?string} */
    private function policy(?string $rate, string $starts, ?string $ends = null, string $treatment = 'taxable'): array
    {
        return [
            'treatment' => $treatment, 'rate' => $rate, 'provenance' => 'synthetic',
            'source_reference' => 'Fictional training example, never a legal rate',
            'effective_from' => $starts, 'effective_to' => $ends,
        ];
    }

    /** @return array{User, Organization, Membership, LegalEntitySummary} */
    private function fixture(string $slug): array
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic invoice preview', $slug);
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $entity = app(LegalEntities::class)->primary($org->id);
        $this->assertInstanceOf(LegalEntitySummary::class, $entity);

        return [$owner, $org, $actor, $entity];
    }

    private function invoice(Organization $org, Membership $actor, LegalEntitySummary $entity): Invoice
    {
        $account = app(CreateAccount::class)->handle($org, $actor, [
            'name' => 'Synthetic client', 'kind' => 'public', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
        ]);
        $project = app(CreateProject::class)->handle($org, $actor, [
            'account_id' => $account->id, 'contract_id' => null, 'code' => 'TEST-PREVIEW', 'name' => 'Synthetic preview work',
            'manager_id' => $actor->id, 'status' => 'active', 'starts' => '2026-01-01', 'ends' => '2026-12-31', 'currency' => 'XOF',
        ]);

        return app(SaveInvoiceDraft::class)->handle($org, $actor, [
            'project_id' => $project->id, 'title' => 'Synthetic draft', 'amount' => 100.1234, 'due' => '2026-06-20',
        ], null, $entity->id);
    }
}
