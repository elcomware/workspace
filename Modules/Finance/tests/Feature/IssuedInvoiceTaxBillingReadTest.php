<?php

namespace Modules\Finance\Tests\Feature;

use App\Contracts\Access\Approvals;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Finance\ClientInvoices;
use App\Contracts\Workspace\PriorityContext;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Actions\CreateProject;
use Modules\Finance\Actions\SaveInvoiceDraft;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Services\BillingBook;
use Modules\Finance\Services\Contracts\FinanceReceivables;
use Modules\Finance\Services\FinanceDashboardData;
use Modules\Finance\Services\OverviewData;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Sales\Actions\CreateAccount;
use Tests\TestCase;

final class IssuedInvoiceTaxBillingReadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10));
    }

    public function test_billing_reader_cannot_have_an_issued_snapshot_until_its_additive_schema_is_installed(): void
    {
        $this->assertDatabaseCount('issued_invoice_tax_snapshots', 0);
        [, $org, $actor, $entity] = $this->fixture();
        $invoice = $this->invoice($org, $actor, $entity);
        $rows = app(BillingBook::class)->invoices($org->id, $entity->id, true);
        $this->assertSame((string) $invoice->id, $rows[0]['id']);
        $this->assertSame(
            DB::getDriverName() === 'pgsql' ? 'legacy_calculated' : null,
            $rows[0]['billingAmounts']['source'] ?? null,
        );
    }

    public function test_postgres_reader_uses_exact_frozen_cents_and_only_reads(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact frozen monetary projection requires PostgreSQL.');
        }
        [, $org, $actor, $entity] = $this->fixture();
        $invoice = $this->invoice($org, $actor, $entity);
        [$snapshot, $activation] = $this->frozenFixture($org, $actor, $entity, $invoice);
        $legacy = $this->invoice($org, $actor, $entity, 'TEST-LEGACY');
        $legacy->lines()->update(['quantity' => '0.900000', 'unit_price' => '100.1234', 'tax_rate' => '17.1234']);

        $payment = DB::table('payments')->insertGetId([
            'organization_id' => $org->id, 'account_id' => $invoice->account_id, 'reference' => 'SYNTHETIC-READER-RECEIPT',
            'currency' => $invoice->currency, 'paid_on' => '2026-06-10', 'method' => 'bank', 'amount' => '0.0001',
            'recorded_by' => $actor->id,
        ]);
        DB::table('allocations')->insert([
            'organization_id' => $org->id, 'payment_id' => $payment, 'invoice_id' => $invoice->id, 'amount' => '0.0001',
        ]);
        DB::table('reviewed_invoice_tax_revocations')->insert([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'activation_id' => $activation,
            'revoked_by' => $actor->id, 'revoked_at' => now(),
        ]);
        DB::table('legal_entities')->where('id', $entity->id)->update(['fiscal_year_start_month' => 7]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $rows = collect(app(BillingBook::class)->invoices($org->id, $entity->id, true))->keyBy('id');
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        $this->assertNotEmpty($queries);
        foreach ($queries as $query) {
            $this->assertMatchesRegularExpression('/^select\b/i', ltrim($query['query']));
        }
        $this->assertCount(1, array_filter($queries, static fn (array $query): bool => str_contains($query['query'], '"issued_invoice_tax_snapshots"')));
        $this->assertSame([
            'source' => 'issued_frozen', 'currency' => $invoice->currency, 'net' => '9999999999999998.9876',
            'tax' => '0.1234', 'gross' => '9999999999999999.1110', 'received' => '0.0001', 'balance' => '9999999999999999.1109',
        ], $rows[(string) $invoice->id]['billingAmounts'] ?? null);
        $this->assertSame(100.12, $rows[(string) $invoice->id]['amount']); // Existing compatibility float is deliberately untouched.
        $this->assertSame([
            'source' => 'legacy_calculated', 'currency' => $legacy->currency, 'net' => '90.1100', 'tax' => '15.4300',
            'gross' => '105.5400', 'received' => '0.0000', 'balance' => '105.5400',
        ], $rows[(string) $legacy->id]['billingAmounts'] ?? null);
        $this->assertStringNotContainsString('Fictional source', json_encode($rows, JSON_THROW_ON_ERROR));
        $this->assertDatabaseCount('issued_invoice_tax_snapshots', 1);

        DB::table('payments')->where('id', $payment)->update(['currency' => 'USD']);
        $this->assertSame('unavailable', collect(app(BillingBook::class)->invoices($org->id, $entity->id, true))->keyBy('id')[(string) $invoice->id]['billingAmounts']['source'] ?? null);
        DB::table('payments')->where('id', $payment)->update(['currency' => $invoice->currency]);
        DB::table('issued_invoice_tax_snapshots')->where('id', $snapshot)->update(['issued_reference' => 'Fictional mismatched reference']);
        $this->assertSame(['source' => 'unavailable', 'currency' => $invoice->currency],
            collect(app(BillingBook::class)->invoices($org->id, $entity->id, true))->keyBy('id')[(string) $invoice->id]['billingAmounts']);
    }

    public function test_database_refuses_a_snapshot_link_to_another_invoice_application(): void
    {
        [, $org, $actor, $entity] = $this->fixture();
        $invoice = $this->invoice($org, $actor, $entity);
        [$id] = $this->frozenFixture($org, $actor, $entity, $invoice);
        $different = $this->invoice($org, $actor, $entity, 'TEST-DIFFERENT');
        $row = (array) DB::table('issued_invoice_tax_snapshots')->where('id', $id)->firstOrFail();
        unset($row['id']);
        $row['invoice_id'] = $different->id;

        try {
            DB::transaction(fn () => DB::table('issued_invoice_tax_snapshots')->insert($row));
            $this->fail('A reviewed snapshot accepted evidence from another invoice.');
        } catch (QueryException $exception) {
            $this->assertContains((string) $exception->getCode(), ['23503', '23000']);
        }
        $this->assertDatabaseCount('issued_invoice_tax_snapshots', 1);
        if (DB::getDriverName() === 'sqlite') {
            $this->assertSame('unavailable', collect(app(BillingBook::class)->invoices($org->id, $entity->id, true))->keyBy('id')[(string) $invoice->id]['billingAmounts']['source'] ?? null);
        }
    }

    public function test_postgres_finance_read_consumers_preserve_frozen_balance_and_refuse_invalid_or_unscoped_evidence(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact frozen monetary projection requires PostgreSQL.');
        }
        [$owner, $org, $actor, $entity] = $this->fixture();
        $frozen = $this->invoice($org, $actor, $entity);
        [$snapshot] = $this->frozenFixture($org, $actor, $entity, $frozen);
        $legacy = $this->invoice($org, $actor, $entity, 'TEST-AGG-LEGACY');
        $legacy->forceFill(['status' => 'issued', 'reference' => 'LEGACY-AGG'])->save();
        $payment = DB::table('payments')->insertGetId([
            'organization_id' => $org->id, 'account_id' => $frozen->account_id, 'reference' => 'SYNTHETIC-AGG-RECEIPT',
            'currency' => $frozen->currency, 'paid_on' => '2026-06-10', 'method' => 'bank', 'amount' => '0.0001', 'recorded_by' => $actor->id,
        ]);
        DB::table('allocations')->insert([
            'organization_id' => $org->id, 'payment_id' => $payment, 'invoice_id' => $frozen->id, 'amount' => '0.0001',
        ]);
        $overview = app(OverviewData::class);
        $dashboard = app(FinanceDashboardData::class);
        $queue = app(FinanceReceivables::class);
        $ctx = new PriorityContext($org->id, $org->slug, $owner->id, $actor->id, ['finance.manage'], '2026-07-01');
        $ordinary = new PriorityContext($org->id, $org->slug, $owner->id, $actor->id, ['people.manage'], '2026-07-01');
        $visibleRows = $dashboard->billing($org, $entity, ['finance.manage'], false)['invoices'];
        $this->assertIsArray($visibleRows);
        $row = collect($visibleRows)->firstWhere('id', (string) $frozen->id);
        $this->assertSame(['state' => 'exact', 'amount' => '0.0001', 'currency' => $entity->currency], $row['payments'][0]['readAmount']);
        $this->assertSame([], $queue->priorities($ordinary));
        $this->assertStringContainsString('9999999999999999.1110 '.$entity->currency, collect($queue->priorities($ctx))->firstWhere('key', 'invoice-'.$frozen->id)->detail);
        $this->assertSame('10000000000000099.2309', $overview->attention($org->id, $entity->id, '2026-07-01', true)[0]['amount']);
        $restricted = $overview->attention($org->id, $entity->id, '2026-07-01', false)[0];
        $this->assertSame(2, $restricted['count']);
        $this->assertSame('unavailable', $restricted['amountState'] ?? null);
        $this->assertNull($restricted['amount']);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $restrictedRows = $dashboard->billing($org, $entity, ['people.manage'], false)['invoices'];
            $this->assertIsArray($restrictedRows);
            $visible = collect($restrictedRows)->keyBy('id');
            $restrictedRead = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        $this->assertCount(2, $visible);
        $this->assertSame('unavailable', $visible[(string) $frozen->id]['billingAmounts']['source']);
        $this->assertSame('legacy_calculated', $visible[(string) $legacy->id]['billingAmounts']['source']);
        foreach ($restrictedRead as $query) {
            $this->assertStringNotContainsString('issued_reference', $query['query']);
            $this->assertStringNotContainsString('applied_gross', $query['query']);
        }

        DB::table('invoices')->where('id', $legacy->id)->update(['currency' => 'USD']);
        $mixed = $overview->attention($org->id, $entity->id, '2026-07-02', true)[0];
        $this->assertSame('mixed_currency', $mixed['amountState'] ?? null);
        $this->assertNull($mixed['amount']);
        DB::table('invoices')->where('id', $legacy->id)->update(['currency' => $entity->currency]);
        $legacyPayment = DB::table('payments')->insertGetId([
            'organization_id' => $org->id, 'account_id' => $legacy->account_id, 'reference' => 'SYNTHETIC-LEGACY-RECEIPT',
            'currency' => $entity->currency, 'paid_on' => '2026-06-10', 'method' => 'bank', 'amount' => '5.0000',
        ]);
        DB::table('allocations')->insert([
            'organization_id' => $org->id, 'payment_id' => $legacyPayment, 'invoice_id' => $legacy->id, 'amount' => '5.0000',
        ]);
        $this->assertSame('10000000000000094.2309', $overview->attention($org->id, $entity->id, '2026-07-02', true)[0]['amount']);
        foreach ([
            ['currency' => 'USD'],
            ['account_id' => $frozen->account_id],
        ] as $mismatchedPayment) {
            DB::table('payments')->where('id', $legacyPayment)->update($mismatchedPayment);
            $untrusted = app(OverviewData::class)->attention($org->id, $entity->id, '2026-07-02', true)[0];
            $this->assertSame('unavailable', $untrusted['amountState'] ?? null);
            $this->assertNull($untrusted['amount']);
            $row = collect(app(BillingBook::class)->invoices($org->id, $entity->id, true))->firstWhere('id', (string) $legacy->id);
            $this->assertArrayNotHasKey('billingAmounts', $row);
            $this->assertSame(5.0, $row['received']);
            DB::table('payments')->where('id', $legacyPayment)->update(['currency' => $entity->currency, 'account_id' => $legacy->account_id]);
        }
        DB::table('issued_invoice_tax_snapshots')->where('id', $snapshot)->update(['issued_reference' => 'Fictional mismatch']);
        $reviews = $overview->attention($org->id, $entity->id, '2026-07-03', true)[0];
        $this->assertSame('unavailable', $reviews['amountState'] ?? null);
        $this->assertNull($reviews['amount']);
        $this->assertStringContainsString('unavailable', collect($queue->priorities($ctx))->firstWhere('key', 'invoice-'.$frozen->id)->detail);
        $invalidRows = app(FinanceDashboardData::class)->billing($org, $entity, ['finance.manage'], false)['invoices'];
        $this->assertIsArray($invalidRows);
        $row = collect($invalidRows)->firstWhere('id', (string) $frozen->id);
        $this->assertSame(['state' => 'unavailable'], $row['payments'][0]['readAmount']);
    }

    public function test_dashboard_reuses_the_authorized_billing_list_when_building_report_postings(): void
    {
        [, $org, $actor, $entity] = $this->fixture();
        $frozen = $this->invoice($org, $actor, $entity);
        $this->frozenFixture($org, $actor, $entity, $frozen);
        $legacy = $this->invoice($org, $actor, $entity, 'TEST-LEGACY');
        $payment = DB::table('payments')->insertGetId([
            'organization_id' => $org->id, 'account_id' => $frozen->account_id, 'reference' => 'SYNTHETIC-REPORT-RECEIPT',
            'currency' => $frozen->currency, 'paid_on' => '2026-06-10', 'method' => 'bank', 'amount' => '1.0001', 'recorded_by' => $actor->id,
        ]);
        DB::table('allocations')->insert(['organization_id' => $org->id, 'payment_id' => $payment, 'invoice_id' => $frozen->id, 'amount' => '1.0001']);
        $book = app(BillingBook::class);
        $expectedPostings = $book->postings($org->id, $entity->id, $entity->isPrimary, $book->invoices($org->id, $entity->id));
        $this->assertTrue(collect($expectedPostings)->contains(fn (array $row): bool => $row['kind'] === 'Receipt' && $row['invoiceId'] === (string) $frozen->id));
        foreach ([['finance.manage'], ['people.manage']] as $permissions) {
            $expectedInvoices = $book->invoices($org->id, $entity->id, in_array('finance.manage', $permissions, true));
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $result = app(FinanceDashboardData::class)->billing($org, $entity, $permissions, true);
                $queries = DB::getQueryLog();
            } finally {
                DB::disableQueryLog();
            }
            $this->assertSame($expectedPostings, $result['postings']);
            $visible = array_map(static function (array $row): array {
                unset($row['client']);

                return $row;
            }, $result['invoices']);
            $this->assertSame($expectedInvoices, $visible);
            $this->assertContains((string) $legacy->id, array_column($visible, 'id'));
            $this->assertCount(1, array_filter($queries, static fn (array $query): bool => preg_match('/^select \\* from "invoices" /i', $query['query']) === 1));
            $this->assertCount(1, array_filter($queries, static fn (array $query): bool => preg_match('/^select \\* from "invoice_lines" /i', $query['query']) === 1));
            $this->assertCount(1, array_filter($queries, static fn (array $query): bool => preg_match('/^select \\* from "allocations" /i', $query['query']) === 1));
            $this->assertCount(1, array_filter($queries, static fn (array $query): bool => preg_match('/^select \\* from "payments" /i', $query['query']) === 1));
        }
    }

    public function test_client_reader_does_not_expose_frozen_or_malformed_allocation_amounts(): void
    {
        [, $org, $actor, $entity] = $this->fixture();
        $frozen = $this->invoice($org, $actor, $entity);
        $this->frozenFixture($org, $actor, $entity, $frozen);
        $legacy = $this->invoice($org, $actor, $entity, 'TEST-PORTAL-LEGACY');
        $legacy->forceFill(['status' => 'issued', 'reference' => 'LEGACY-PORTAL', 'account_id' => $frozen->account_id, 'project_id' => $frozen->project_id])->save();
        $legacy->lines()->update(['quantity' => '1', 'unit_price' => '100.0000', 'tax_rate' => '0']);
        $payment = DB::table('payments')->insertGetId([
            'organization_id' => $org->id, 'account_id' => $frozen->account_id, 'reference' => 'SYNTHETIC-PORTAL-RECEIPT',
            'currency' => $legacy->currency, 'paid_on' => '2026-06-10', 'method' => 'bank', 'amount' => '60.0000',
        ]);
        DB::table('allocations')->insert([
            'organization_id' => $org->id, 'payment_id' => $payment, 'invoice_id' => $legacy->id, 'amount' => '30.0000',
        ]);
        $client = app(ClientInvoices::class);
        $read = fn () => collect($client->issued($org->id, $frozen->account_id, (int) $frozen->project_id))->keyBy('id');

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $rows = $read();
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        $this->assertCount(2, $rows);
        $this->assertSame('unavailable', $rows[(string) $frozen->id]->amountState ?? null);
        $this->assertNull($rows[(string) $frozen->id]->amount);
        $this->assertNull($rows[(string) $frozen->id]->balance);
        $this->assertSame([], $rows[(string) $frozen->id]->lines);
        $this->assertSame([], $rows[(string) $frozen->id]->receipts);
        $this->assertSame('Unavailable', $rows[(string) $frozen->id]->status);
        $this->assertSame('legacy', $rows[(string) $legacy->id]->amountState);
        $this->assertSame(100.0, $rows[(string) $legacy->id]->amount);
        $this->assertSame(70.0, $rows[(string) $legacy->id]->balance);
        $this->assertSame([['reference' => 'SYNTHETIC-PORTAL-RECEIPT', 'paid' => '2026-06-10', 'method' => 'bank', 'amount' => 30.0]], $rows[(string) $legacy->id]->receipts);
        $this->assertSame([], $client->issued($org->id, $frozen->account_id, (int) $frozen->project_id + 1000));
        foreach ($queries as $query) {
            $this->assertMatchesRegularExpression('/^select\\b/i', ltrim($query['query']));
        }
        $markerQueries = array_values(array_filter($queries, static fn (array $query): bool => str_contains($query['query'], '"issued_invoice_tax_snapshots"')));
        $this->assertCount(1, $markerQueries);
        $this->assertCount(1, array_filter($queries, static fn (array $query): bool => str_contains($query['query'], 'as allocated_total')));
        $this->assertMatchesRegularExpression('/^select "invoice_id" from /i', ltrim($markerQueries[0]['query']));
        $this->assertStringNotContainsString('Fictional source', json_encode($rows, JSON_THROW_ON_ERROR));

        foreach ([
            ['currency' => $legacy->currency === 'EUR' ? 'USD' : 'EUR'],
            ['currency' => $legacy->currency, 'amount' => '10.0000'],
        ] as $badPayment) {
            DB::table('payments')->where('id', $payment)->update($badPayment);
            $row = $read()[(string) $legacy->id];
            $this->assertSame('unavailable', $row->amountState);
            $this->assertSame('Unavailable', $row->status);
            $this->assertNull($row->amount);
            $this->assertNull($row->balance);
            $this->assertSame([], $row->lines);
            $this->assertSame([], $row->receipts);
        }
    }

    public function test_client_read_validates_payment_wide_totals_without_exposing_other_project_allocations(): void
    {
        [, $org, $actor, $entity] = $this->fixture();
        $one = $this->invoice($org, $actor, $entity, 'TEST-PORTAL-ONE');
        $two = $this->invoice($org, $actor, $entity, 'TEST-PORTAL-TWO', $one->account_id);
        $one->forceFill(['status' => 'issued', 'reference' => 'PORTAL-ONE'])->save();
        $two->forceFill(['status' => 'issued', 'reference' => 'PORTAL-TWO'])->save();
        $this->assertNotSame($one->project_id, $two->project_id);
        foreach ([$one, $two] as $i) {
            $i->lines()->update(['quantity' => '1', 'unit_price' => '100.0000', 'tax_rate' => '0']);
        }
        $payment = DB::table('payments')->insertGetId([
            'organization_id' => $org->id, 'account_id' => $one->account_id, 'reference' => 'SYNTHETIC-SHARED-RECEIPT',
            'currency' => $one->currency, 'paid_on' => '2026-06-10', 'method' => 'bank', 'amount' => '60.0000',
        ]);
        foreach ([$one, $two] as $i) {
            DB::table('allocations')->insert(['organization_id' => $org->id, 'payment_id' => $payment, 'invoice_id' => $i->id, 'amount' => '30.0000']);
        }
        $reader = app(ClientInvoices::class);
        $row = static fn (Invoice $i) => $reader->issued($org->id, $i->account_id, (int) $i->project_id)[0];
        foreach ([$one, $two] as $i) {
            $this->assertSame('legacy', $row($i)->amountState);
            $this->assertSame(70.0, $row($i)->balance);
            $this->assertSame([30.0], array_column($row($i)->receipts, 'amount'));
            $this->assertSame($i->reference, $row($i)->reference);
        }
        DB::table('allocations')->where('payment_id', $payment)->update(['amount' => '40.0000']);
        foreach ([$one, $two] as $i) {
            $this->assertSame('unavailable', $row($i)->amountState);
            $this->assertSame([], $row($i)->receipts);
        }
        DB::table('allocations')->where('payment_id', $payment)->where('invoice_id', $two->id)->update([
            'amount' => DB::getDriverName() === 'pgsql' ? 'NaN' : 'not-a-decimal',
        ]);
        $this->assertSame('unavailable', $row($one)->amountState);
        $this->assertSame([], $row($one)->receipts);
        DB::table('allocations')->where('payment_id', $payment)->where('invoice_id', $two->id)->delete();
        DB::table('allocations')->where('payment_id', $payment)->update(['amount' => '99999999999.9700']);
        DB::table('payments')->where('id', $payment)->update(['amount' => '99999999999.9800']);
        $one->lines()->update(['unit_price' => '99999999999.9600']);
        $this->assertSame('unavailable', $row($one)->amountState);
        $one->lines()->update(['unit_price' => '99999999999.9800']);
        $this->assertSame('legacy', $row($one)->amountState);
        $this->assertSame(0.01, $row($one)->balance);
        $one->lines()->update(['unit_price' => '9999999999999999.9900']);
        $this->assertSame('unavailable', $row($one)->amountState);
    }

    public function test_client_read_refuses_malformed_stored_decimals_without_throwing(): void
    {
        [, $org, $actor, $entity] = $this->fixture();
        $invoice = $this->invoice($org, $actor, $entity, 'MALFORMED-PORTAL');
        $invoice->forceFill(['status' => 'issued', 'reference' => 'MALFORMED-PORTAL'])->save();
        $payment = DB::table('payments')->insertGetId([
            'organization_id' => $org->id, 'account_id' => $invoice->account_id, 'reference' => 'MALFORMED-RECEIPT',
            'currency' => $invoice->currency, 'paid_on' => '2026-06-10', 'method' => 'bank', 'amount' => '60.0000',
        ]);
        DB::table('allocations')->insert(['organization_id' => $org->id, 'payment_id' => $payment, 'invoice_id' => $invoice->id, 'amount' => '30.0000']);
        $read = fn () => app(ClientInvoices::class)->issued($org->id, $invoice->account_id, (int) $invoice->project_id)[0];
        $this->assertSame('legacy', $read()->amountState);
        $invalid = DB::getDriverName() === 'pgsql' ? ['NaN'] : ['not-a-decimal', '0.00001', '0'];
        foreach ($invalid as $value) {
            DB::table('allocations')->where('payment_id', $payment)->update(['amount' => $value]);
            $this->assertSame('unavailable', $read()->amountState);
            $this->assertSame([], $read()->receipts);
            DB::table('allocations')->where('payment_id', $payment)->update(['amount' => '30.0000']);
            DB::table('payments')->where('id', $payment)->update(['amount' => $value]);
            $this->assertSame('unavailable', $read()->amountState);
            $this->assertNull($read()->balance);
            DB::table('payments')->where('id', $payment)->update(['amount' => '60.0000']);
        }
        foreach (DB::getDriverName() === 'pgsql' ? ['NaN'] : ['not-a-decimal', '1.00001'] as $value) {
            foreach (DB::getDriverName() === 'pgsql' ? ['unit_price', 'quantity'] : ['unit_price', 'tax_rate', 'quantity'] as $field) {
                $fieldValue = $field === 'quantity' && $value === '1.00001' ? '1.0000001' : $value;
                $invoice->lines()->update([$field => $fieldValue]);
                $row = $read();
                $this->assertSame('unavailable', $row->amountState);
                $this->assertNull($row->amount);
                $this->assertSame([], $row->lines);
                $invoice->lines()->update([$field => match ($field) {
                    'tax_rate' => '0', 'quantity' => '1', default => '100'
                }]);
            }
        }
    }

    /** @return array{int,int} */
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

    private function invoice(Organization $org, Membership $actor, LegalEntitySummary $entity, string $code = 'TEST-REVIEW', ?int $accountId = null): Invoice
    {
        $accountId ??= app(CreateAccount::class)->handle($org, $actor, [
            'name' => 'Fictional client', 'kind' => 'public', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
        ])->id;
        $project = app(CreateProject::class)->handle($org, $actor, [
            'account_id' => $accountId, 'contract_id' => null, 'code' => $code, 'name' => 'Fictional internal work',
            'manager_id' => $actor->id, 'status' => 'active', 'starts' => '2026-01-01', 'ends' => '2026-12-31', 'currency' => 'XOF',
        ]);

        return app(SaveInvoiceDraft::class)->handle($org, $actor, [
            'project_id' => $project->id, 'title' => 'Fictional draft', 'amount' => 100.1234, 'due' => '2026-06-20',
        ], null, $entity->id);
    }
}
