<?php

namespace Modules\Finance\Tests\Feature;

use App\Contracts\Access\Approvals;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Finance\Models\Invoice;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Sales\Actions\CreateAccount;
use Tests\TestCase;

final class ReceivablesDueTest extends TestCase
{
    use RefreshDatabase;

    public function test_read_requires_explicit_entity_and_finance_access_and_does_not_provision_books(): void
    {
        $this->withoutVite();
        $this->seed(JurisdictionPackSeeder::class);
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic receivables', 'synthetic-receivables');
        $foreign = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Other receivables', 'other-receivables');
        $entity = app(LegalEntities::class)->primary($org->id);
        $foreignEntity = app(LegalEntities::class)->primary($foreign->id);
        $this->assertNotNull($entity);
        $this->assertNotNull($foreignEntity);
        $url = "/work/{$org->slug}/finance/receivables-due";
        $this->actingAs($owner)->getJson($url)->assertUnprocessable()->assertJsonValidationErrors('entity');
        $this->getJson($url.'?entity=999999999999999999999999')->assertUnprocessable()->assertJsonValidationErrors('entity');
        $this->getJson($url.'?entity='.$foreignEntity->id)->assertNotFound();
        $member = User::factory()->create();
        Membership::create(['organization_id' => $org->id, 'user_id' => $member->id, 'status' => 'active']);
        $this->actingAs($member)->get($url.'?entity='.$entity->id)->assertForbidden();
        $periods = DB::table('fiscal_periods')->count();
        $ledger = DB::table('ledger_accounts')->count();
        $response = $this->actingAs($owner)->get($url.'?entity='.$entity->id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('finance/receivables-due')
                ->where('entity.id', $entity->id)->where('bucket', 'upcoming')
                ->where('exactAmounts', DB::getDriverName() === 'pgsql')->has('rows', 0));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertDatabaseCount('fiscal_periods', $periods);
        $this->assertDatabaseCount('ledger_accounts', $ledger);
        $this->assertDatabaseCount('journal_entries', 0);
        DB::table('legal_entities')->where('id', $entity->id)->update(['status' => 'archived']);
        $this->get($url.'?entity='.$entity->id)->assertNotFound();
    }

    /** @return array{int, int} */
    private function frozenFixture(Organization $org, Membership $actor, LegalEntitySummary $entity, Invoice $invoice): array
    {
        // Synthetic stored read fixture, not a call to the application's issue or settlement path.
        $version = DB::table('invoice_tax_policy_versions')->insertGetId([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'recorded_by' => $actor->id,
            'treatment' => 'taxable', 'rate' => '17.1234', 'provenance' => 'unverified', 'source_reference' => 'Fictional source',
            'effective_from' => '2026-06-01', 'recorded_at' => now(),
        ]);
        $approval = app(Approvals::class)->open($org, $actor, 'Fictional read fixture');
        $activation = DB::table('reviewed_invoice_tax_activations')->insertGetId([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'version_id' => $version, 'approval_id' => $approval,
            'activated_by' => $actor->id, 'fingerprint' => str_repeat('a', 64), 'starts_on' => '2026-06-10', 'ends_on' => '2026-06-30',
            'fiscal_year_starts_on' => '2026-01-01', 'fiscal_year_ends_on' => '2026-12-31', 'activated_at' => now(),
        ]);
        $invoice->forceFill(['status' => 'partially_paid', 'reference' => 'SYN-FROZEN'])->save();
        $base = ['organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'invoice_id' => $invoice->id, 'currency' => $invoice->currency,
            'issue_date' => $invoice->issued_on->toDateString()];
        $amounts = DB::getDriverName() === 'pgsql'
            ? ['net' => '9999999999999998.9876', 'tax' => '0.1234', 'gross' => '9999999999999999.1110']
            : ['net' => '100.1200', 'tax' => '17.1400', 'gross' => '117.2600'];
        $app = DB::table('draft_invoice_tax_applications')->insertGetId($base + $amounts + [
            'line_id' => $invoice->lines()->sole()->id, 'activation_id' => $activation, 'applied_by' => $actor->id,
            'draft_fingerprint' => str_repeat('a', 64), 'fiscal_year_starts_on' => '2026-01-01', 'fiscal_year_ends_on' => '2026-12-31',
            'treatment' => 'taxable', 'rate' => '17.1234', 'quantity' => '1.000000', 'unit_price' => $amounts['net'],
            'policy_evidence' => json_encode(['sourceReference' => 'Fictional source'], JSON_THROW_ON_ERROR), 'applied_at' => now(),
        ]);
        $snapshot = DB::table('issued_invoice_tax_snapshots')->insertGetId($base + $amounts + [
            'application_id' => $app, 'issued_reference' => $invoice->reference, 'frozen_at' => now(),
        ]);

        return [$snapshot, $activation];
    }

    public function test_exact_due_amount_requires_frozen_invoice_and_current_posted_payment_evidence(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact amounts require PostgreSQL.');
        }
        $this->withoutVite();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10));
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Exact receivables', 'exact-receivables');
        $actor = $org->memberships()->firstOrFail();
        $entity = app(LegalEntities::class)->primary($org->id);
        self::assertInstanceOf(LegalEntitySummary::class, $entity);
        $client = app(CreateAccount::class)->handle($org, $actor, [
            'name' => 'Synthetic client', 'kind' => 'public', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
        ]);
        $tenant = ['organization_id' => $org->id, 'legal_entity_id' => $entity->id];
        $period = DB::table('fiscal_periods')->where($tenant)->where('starts', '<=', '2026-06-10')->where('ends', '>=', '2026-06-10')->value('id');
        $period ??= DB::table('fiscal_periods')->insertGetId($tenant + ['starts' => '2026-06-01', 'ends' => '2026-06-30', 'status' => 'open']);
        $ledgers = DB::table('ledger_accounts')->where($tenant)->whereIn('role', ['receivable', 'cash'])->pluck('id', 'role');
        foreach (['receivable' => '411', 'cash' => '521'] as $role => $code) {
            $ledgers[$role] ??= DB::table('ledger_accounts')->insertGetId($tenant + [
                'code' => $code, 'name' => $role, 'role' => $role, 'category' => 'asset', 'normal_side' => 'debit', 'active' => true,
            ]);
        }
        $entry = function (string $ref, string $amount, bool $receipt, ?int $reverses = null) use ($tenant, $period, $ledgers, $actor): int {
            $id = DB::table('journal_entries')->insertGetId($tenant + [
                'period_id' => $period, 'reference' => $ref, 'transaction_date' => '2026-06-10', 'description' => 'Synthetic evidence',
                'currency' => 'XOF', 'status' => 'posted', 'posted_at' => now(), 'posted_by' => $actor->id, 'reversal_of_id' => $reverses,
            ]);
            foreach (['receivable', 'cash'] as $role) {
                $debit = ($role === 'cash') === $receipt;
                DB::table('journal_lines')->insert([
                    'organization_id' => $tenant['organization_id'], 'entry_id' => $id, 'ledger_account_id' => $ledgers[$role],
                    'debit' => $debit ? $amount : '0.0000', 'credit' => $debit ? '0.0000' : $amount,
                ]);
            }

            return $id;
        };
        $invoice = Invoice::query()->create($tenant + [
            'account_id' => $client->id, 'reference' => 'Frozen fixture', 'issued_on' => '2026-06-10', 'due_on' => '2026-06-13',
            'status' => 'issued', 'currency' => 'XOF', 'entry_id' => $entry('Synthetic-issued', '9999999999999999.1110', false),
        ]);
        DB::table('invoice_lines')->insert([
            'organization_id' => $org->id, 'invoice_id' => $invoice->id, 'description' => 'Synthetic line',
            'quantity' => '1.000000', 'unit_price' => '9999999999999998.9876', 'tax_rate' => '0.0000',
        ]);
        [$snapshot] = $this->frozenFixture($org, $actor, $entity, $invoice);
        foreach ([
            ['Today without evidence', '2026-06-09', '2026-06-10', 'issued'],
            ['Late without evidence', '2026-06-08', '2026-06-09', 'overdue'],
            ['Future issue excluded', '2026-06-11', '2026-06-14', 'issued'],
            ['Settled excluded', '2026-06-09', '2026-06-11', 'paid'],
            ['Draft excluded', '2026-06-09', '2026-06-11', 'draft'],
            ['Voided excluded', '2026-06-09', '2026-06-11', 'void'],
        ] as [$reference, $issue, $due, $status]) {
            Invoice::query()->create($tenant + [
                'account_id' => $client->id, 'reference' => $reference, 'issued_on' => $issue, 'due_on' => $due,
                'status' => $status, 'currency' => 'XOF',
            ]);
        }
        $receipt = $entry('Synthetic-receipt', '0.0001', true);
        $payment = DB::table('payments')->insertGetId([
            'organization_id' => $org->id, 'account_id' => $client->id, 'reference' => 'Synthetic receipt',
            'currency' => 'XOF', 'paid_on' => '2026-06-10', 'method' => 'bank', 'amount' => '0.0001', 'entry_id' => $receipt,
        ]);
        DB::table('allocations')->insert([
            'organization_id' => $org->id, 'payment_id' => $payment, 'invoice_id' => $invoice->id, 'amount' => '0.0001',
        ]);
        $url = "/work/{$org->slug}/finance/receivables-due?entity={$entity->id}";
        $this->actingAs($owner)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('today', '2026-06-10')->has('rows', 2)->where('rows.0.reference', 'Today without evidence')->where('rows.0.amount', null)
            ->where('rows.1.reference', 'SYN-FROZEN')->where('rows.1.amount', '9999999999999999.1109')->where('rows.1.currency', 'XOF')
            ->missing('total')->missing('projectedCash'));
        $this->get($url.'&bucket=overdue')->assertInertia(fn (Assert $page) => $page
            ->has('rows', 1)->where('rows.0.reference', 'Late without evidence')->where('rows.0.due', '2026-06-09')->where('rows.0.amount', null));
        DB::table('payments')->where('id', $payment)->update(['paid_on' => '2026-06-11']);
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('rows.1.amount', null));
        DB::table('payments')->where('id', $payment)->update(['paid_on' => '2026-06-10']);
        $entry('Synthetic-reversal', '0.0001', false, $receipt);
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('rows.1.amount', null));
        $this->assertDatabaseCount('issued_invoice_tax_snapshots', 1);
        $this->assertDatabaseHas('issued_invoice_tax_snapshots', ['id' => $snapshot]);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('allocations', 1);
        $this->assertDatabaseCount('journal_entries', 3);
    }
}
