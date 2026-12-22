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
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Delivery\Actions\CreateProject;
use Modules\Finance\Actions\SaveInvoiceDraft;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\InvoiceTaxPolicyVersion;
use Modules\Finance\Services\ReviewedInvoiceDraftTax;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Sales\Actions\CreateAccount;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class ReviewedInvoiceDraftTaxApplicationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10));
    }

    public function test_reviewed_tax_application_is_closed_until_exact_issuance_is_released(): void
    {
        [$owner, $org, $actor, $entity] = $this->fixture();
        $invoice = $this->invoice($org, $actor, $entity);
        try {
            app(ReviewedInvoiceDraftTax::class)->apply($org, $actor, $entity->id, $invoice->id, 1, 'taxable', '2026-06-10', str_repeat('a', 64));
            $this->fail('Unpublished application unexpectedly succeeded.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
            $this->assertSame('not_released', $exception->getMessage());
        }
        $this->assertDatabaseCount('draft_invoice_tax_applications', 0);
        $this->assertSame('0.0000', $invoice->lines()->sole()->tax_rate);
    }

    public function test_postgres_reviewed_tax_is_exact_append_only_without_writing_invoice_money(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact draft applications require PostgreSQL.');
        }
        [$owner, $org, $actor, $entity] = $this->fixture();
        [, $author] = $this->member($org, $actor, 'executive_director');
        [$reviewer, $reviewerMember] = $this->member($org, $actor, 'executive_director');
        [, $ordinary] = $this->member($org, $actor, 'member');
        $invoice = $this->invoice($org, $actor, $entity);
        DB::table('legal_entities')->where('id', $entity->id)->update(['fiscal_year_start_month' => 7]);
        $policy = $this->tax($org, $entity, $author);
        $base = "/work/{$org->slug}/finance";
        $review = $base."/tax-estimate-policies/{$policy->id}/review";
        $internal = $base."/tax-estimate-policies/{$policy->id}/internal-use";
        $service = app(ReviewedInvoiceDraftTax::class);
        $read = fn (): array => $service->state($org, $actor, $entity->id, $invoice->id);
        $apply = fn (int $activation, string $date, string $revision): array => $service->apply(
            $org, $actor, $entity->id, $invoice->id, $activation, 'taxable', $date, $revision,
        );
        config(['finance-estimates.reviewed_draft_tax_application' => true]);
        try {
            $service->state($org, $ordinary, $entity->id, $invoice->id);
            $this->fail('Unprivileged invoice tax read unexpectedly succeeded.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $initial = $read();
        $this->assertSame('none', $initial['state']);
        $this->assertSame('2026-06-10', $initial['issueDate']);
        $revision = $initial['draftRevision'];
        $this->assertIsString($revision);
        $this->assertRejected('policy', fn () => $apply(1, '2026-06-10', $revision));
        $this->actingAs($owner);

        $fingerprint = $this->postJson($review, [
            'entity' => $entity->id, 'reviewer_id' => $reviewerMember->id, 'assessment_date' => '2026-06-10',
            'source_revision' => 'Fictional draft review', 'basis' => 'exclusive_net', 'rounding_mode' => 'half_even', 'rounding_scale' => 2,
        ])->assertCreated()->json('review.fingerprint');
        $this->actingAs($reviewer)->postJson($review.'/decision', [
            'entity' => $entity->id, 'fingerprint' => $fingerprint, 'decision' => 'approved',
        ])->assertOk();
        $activation = $this->postJson($internal.'/activate', [
            'entity' => $entity->id, 'starts_on' => '2026-06-10', 'ends_on' => '2026-06-30',
        ])->assertCreated()->json('activation.id');
        $this->assertIsInt($activation);
        $this->assertRejected('issue_date', fn () => $apply($activation, '2026-06-09', $revision));
        $this->assertRejected('policy', fn () => $apply($activation + 1, '2026-06-10', $revision));
        $response = $apply($activation, '2026-06-10', $revision);
        $this->assertSame('applied', $response['state']);
        $this->assertSame('100.1200', $response['application']['net']);
        $this->assertSame('17.1400', $response['application']['tax']);
        $this->assertSame('117.2600', $response['application']['gross']);
        $this->assertSame('2025-07-01', $response['application']['fiscalYearStartsOn']);
        $this->assertStringNotContainsString('Fictional fixture, not a legal reference', json_encode($response, JSON_THROW_ON_ERROR));
        $this->assertRejected('draft_revision', fn () => $apply($activation, '2026-06-10', $revision));
        $this->assertSame('draft', $invoice->refresh()->status);
        $this->assertStringStartsWith('DRAFT-', $invoice->reference);
        $this->assertSame('0.0000', $invoice->lines()->sole()->tax_rate);
        $this->assertDatabaseCount('reviewed_invoice_tax_estimates', 0);
        $this->assertDatabaseCount('journal_entries', 0);
        $this->assertDatabaseCount('payments', 0);

        $this->put($base."/invoices/{$invoice->id}", [
            'projectId' => $invoice->project_id, 'title' => 'Revised fictional draft', 'amount' => '200.1234', 'due' => '2026-06-20',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $updated = $read();
        $this->assertSame('stale', $updated['state']);
        $this->assertSame('117.2600', $updated['application']['gross']);
        $newRevision = $updated['draftRevision'];
        $this->assertIsString($newRevision);
        $this->assertNotSame($revision, $newRevision);
        $this->assertRejected('draft_revision', fn () => $apply($activation, '2026-06-10', $revision));
        $newApplication = $apply($activation, '2026-06-10', $newRevision);
        $this->assertSame('200.1200', $newApplication['application']['net']);
        DB::table('legal_entities')->where('id', $entity->id)->update(['fiscal_year_start_month' => 1]);
        $this->assertSame('stale', $read()['state']);
        $this->assertRejected('policy', fn () => $apply($activation, '2026-06-10', $newApplication['draftRevision']));
        DB::table('legal_entities')->where('id', $entity->id)->update(['fiscal_year_start_month' => 7]);
        $this->postJson($internal.'/revoke', ['entity' => $entity->id])->assertOk();
        $this->assertSame('stale', $read()['state']);
        $this->assertIsString($newApplication['draftRevision']);
        $this->assertRejected('policy', fn () => $apply($activation, '2026-06-10', $newApplication['draftRevision']));
        $this->assertDatabaseHas('draft_invoice_tax_applications', ['invoice_id' => $invoice->id, 'gross' => '117.2600']);
        $sibling = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Fictional active entity', 'legal_form' => 'SARL', 'country' => $entity->country]);
        $this->actingAs($owner)->post("/work/{$org->slug}/access/entities/{$sibling->id}/primary")->assertRedirect();
        $this->post("/work/{$org->slug}/access/entities/{$entity->id}/archive")->assertRedirect();
        $this->assertDatabaseHas('legal_entities', ['id' => $entity->id, 'status' => 'archived']);
        $this->assertRejected('entity', fn () => $apply($activation, '2026-06-10', $newApplication['draftRevision']));
        $this->assertSame('stale', $read()['state']);
        $this->assertDatabaseCount('draft_invoice_tax_applications', 2);
    }

    private function assertRejected(string $field, callable $attempt): void
    {
        try {
            $attempt();
            $this->fail('Expected reviewed draft tax validation to reject '.$field.'.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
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
