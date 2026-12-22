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
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Actions\ReverseJournalEntry;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\Exports\ManagementWorkbook;
use Modules\Finance\Services\ManagementBalanceSheet;
use Modules\Finance\Services\ReportCurrencyMismatch;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;
use ZipArchive;

final class ManagementBalanceSheetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10));
    }

    public function test_position_signs_historical_accounts_and_actual_result_transfers_do_not_double_count(): void
    {
        [$org, $actor, $entity] = $this->fixture('position-transfers');
        $extraIncome = $this->account($org, $entity, '825', 8, 'income');
        $extraExpense = $this->account($org, $entity, '815', 8, 'expense');
        $cash = $this->account($org, $entity, '521');
        $capital = $this->account($org, $entity, '101');
        $sales = $this->account($org, $entity, '701');
        $expense = $this->account($org, $entity, '601');
        $depreciation = $this->account($org, $entity, '284');
        $receivable = $this->account($org, $entity, '411');
        $supplier = $this->account($org, $entity, '401');
        $carry = $this->account($org, $entity, '121');
        $result = $this->account($org, $entity, '131');

        $this->record($org, $actor, $entity, '2024-01-15', [[$cash, '1000', '0'], [$capital, '0', '1000']]);
        $this->record($org, $actor, $entity, '2025-01-03', [[$cash, '100', '0'], [$sales, '0', '100']]);
        $this->record($org, $actor, $entity, '2025-01-04', [[$expense, '30', '0'], [$cash, '0', '30']]);
        $this->record($org, $actor, $entity, '2025-01-05', [[$expense, '5', '0'], [$depreciation, '0', '5']]);
        $this->record($org, $actor, $entity, '2025-01-06', [[$receivable, '25', '0'], [$supplier, '0', '25']]);
        $this->record($org, $actor, $entity, '2025-01-07', [[$cash, '10', '0'], [$extraIncome, '0', '10']]);
        $this->record($org, $actor, $entity, '2025-01-08', [[$extraExpense, '2', '0'], [$cash, '0', '2']]);
        $this->record($org, $actor, $entity, '2025-01-09', [[$cash, '200', '0'], [$sales, '0', '200']], 'draft');

        $close = $this->record($org, $actor, $entity, '2025-02-01', [
            [$sales, '100', '0'], [$extraIncome, '10', '0'], [$expense, '0', '35'], [$extraExpense, '0', '2'], [$result, '0', '73'],
        ]);
        $this->record($org, $actor, $entity, '2025-02-02', [[$result, '73', '0'], [$carry, '0', '73']]);
        app(ReverseJournalEntry::class)->handle($org, $actor, $close, null, '2025-03-01');
        LedgerAccount::query()->whereKey($depreciation)->update(['active' => false]);
        $service = app(ManagementBalanceSheet::class);

        $unclosed = $service->forEntity($org->id, $entity, '2025-01-31');
        $this->assertSame('2024-01-31', $unclosed['priorAsAt']);
        $this->assertSame(['current' => '1098.0000', 'prior' => '1000.0000', 'variance' => '98.0000'], $unclosed['totals']['assets']);
        $this->assertSame('25.0000', $unclosed['totals']['liabilities']['current']);
        $this->assertSame('1000.0000', $unclosed['totals']['equity']['current']);
        $this->assertSame('73.0000', $unclosed['totals']['untransferredResult']['current']);
        $this->assertSame('1073.0000', $unclosed['totals']['totalEquity']['current']);
        $this->assertSame(['current' => true, 'prior' => true], $unclosed['balanced']);
        $contra = array_values(array_filter($unclosed['groups']['assets'], static fn (array $row): bool => $row['code'] === '284'))[0] ?? $this->fail('Missing contra asset.');
        $this->assertSame('-5.0000', $contra['current']);
        $this->assertFalse($contra['active']);
        $this->assertSame(['section' => 'ledger', 'entity' => $entity->id, 'account' => $depreciation, 'from' => '2025-01-31', 'to' => '2025-01-31'], $contra['ledger']['current'] ?? null);

        foreach (['2025-02-01' => '131', '2025-02-02' => '121'] as $date => $transferredAccount) {
            $closed = $service->forEntity($org->id, $entity, $date);
            $this->assertSame('1073.0000', $closed['totals']['equity']['current']);
            $this->assertSame('0.0000', $closed['totals']['untransferredResult']['current']);
            $this->assertSame('1073.0000', $closed['totals']['totalEquity']['current']);
            $transferred = array_values(array_filter($closed['groups']['equity'], static fn (array $row): bool => $row['code'] === $transferredAccount));
            $this->assertSame('73.0000', $transferred[0]['current'] ?? null);
        }

        $reopened = $service->forEntity($org->id, $entity, '2025-03-01');
        $this->assertSame('73.0000', $reopened['totals']['untransferredResult']['current']);
        $this->assertSame('1073.0000', $reopened['totals']['totalEquity']['current']);
        $this->assertSame('1098.0000', $reopened['totals']['liabilitiesAndEquity']['current']);
        $this->assertTrue($reopened['balanced']['current']);
    }

    public function test_cutoff_leap_comparison_entity_scope_and_unclassified_zero_net_stay_visible(): void
    {
        [$org, $actor, $entity] = $this->fixture('position-dates');
        [$otherOrg, $otherActor, $otherEntity] = $this->fixture('position-other-org');
        $sibling = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Sibling', 'legal_form' => 'SARL', 'country' => 'BJ']);
        app(ApplyChartOfAccounts::class)->handle($org, $sibling->id);
        $siblingLegal = $this->summary($org, $sibling->id);
        $this->recordContribution($otherOrg, $otherActor, $otherEntity, '2023-02-01', '1000');
        $this->recordContribution($org, $actor, $siblingLegal, '2023-02-01', '2000');
        $this->recordContribution($org, $actor, $entity, '2023-02-28', '4.1250');
        $this->recordContribution($org, $actor, $entity, '2023-03-01', '5.1250');
        $this->recordContribution($org, $actor, $entity, '2024-02-29', '1.0001');
        $later = $this->recordContribution($org, $actor, $entity, '2024-03-01', '500');
        $unknown = $this->account($org, $entity, '4599', null, 'asset');
        $cash = $this->account($org, $entity, '521');
        $this->record($org, $actor, $entity, '2024-02-29', [[$unknown, '12', '0'], [$cash, '0', '12']]);
        $this->record($org, $actor, $entity, '2024-02-29', [[$cash, '12', '0'], [$unknown, '0', '12']]);
        DB::table('journal_entries')->where('id', $later->id)->update(['currency' => 'XAF']);

        $service = app(ManagementBalanceSheet::class);
        $report = $service->forEntity($org->id, $entity, '2024-02-29');
        $this->assertSame('2023-02-28', $report['priorAsAt']);
        $this->assertSame(['current' => '10.2501', 'prior' => '4.1250', 'variance' => '6.1251'], $report['totals']['assets']);
        $this->assertSame('0.0000', $report['totals']['difference']['current']);
        $this->assertSame(['current' => false, 'prior' => true], $report['balanced']);
        $this->assertSame([['key' => 'unclassified_accounts', 'count' => 1]], $report['warnings']);
        $this->assertSame($unknown, $report['groups']['unclassified'][0]['id']);
        $this->assertSame('0.0000', $report['groups']['unclassified'][0]['current']);

        try {
            $service->forEntity($org->id, $entity, '2024-03-01');
            $this->fail('Expected mixed-currency report to be unavailable.');
        } catch (ReportCurrencyMismatch $error) {
            $this->assertSame(['XAF'], $error->currencies);
        }

        foreach (['2026-02-29', '2026-06-11', 'garbage'] as $invalid) {
            try {
                $service->forEntity($org->id, $entity, $invalid);
                $this->fail('Expected an invalid balance sheet date.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('as_at', $error->errors());
            }
        }
    }

    public function test_out_of_scope_legacy_account_is_counted_without_exposing_its_identity(): void
    {
        [$org, $actor, $entity] = $this->fixture('position-orphan');
        $sibling = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Sibling', 'legal_form' => 'SARL', 'country' => 'BJ']);
        app(ApplyChartOfAccounts::class)->handle($org, $sibling->id);
        $foreignId = $this->account($org, $this->summary($org, $sibling->id), '521');
        $cash = $this->account($org, $entity, '521');
        $legacy = $this->recordContribution($org, $actor, $entity, '2025-01-01', '5.0000');
        // The older FK scopes account identity to its organization, not the entry entity.
        DB::table('journal_lines')->where('entry_id', $legacy->id)->where('ledger_account_id', $cash)->update(['ledger_account_id' => $foreignId]);

        $base = "/work/{$org->slug}/finance";
        $query = '?'.http_build_query(['entity' => $entity->id, 'as_at' => '2025-01-01']);
        $this->actingAs(User::query()->findOrFail($actor->user_id))->getJson($base.'/reports/balance-sheet'.$query)->assertOk()
            ->assertJsonPath('groups.unclassified.0.key', 'unclassified-1')
            ->assertJsonPath('groups.unclassified.0.id', null)
            ->assertJsonPath('groups.unclassified.0.code', null)
            ->assertJsonPath('groups.unclassified.0.name', null)
            ->assertJsonPath('groups.unclassified.0.ledger', null)
            ->assertJsonPath('groups.unclassified.0.current', '5.0000')
            ->assertJsonPath('balanced.current', false);
        $download = $this->get($base.'/export/balance-sheet'.$query)->assertOk();
        $this->assertStringContainsString('account,unclassified,,,,'.$entity->id.',', $download->streamedContent());
    }

    public function test_postgresql_retains_exact_large_amount_and_fractional_comparison(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('SQLite does not preserve NUMERIC(20,4) at this magnitude.');
        }
        [$org, $actor, $entity] = $this->fixture('position-postgres-scale');
        $this->recordContribution($org, $actor, $entity, '2024-01-01', '1234567890123456.1234');
        $this->recordContribution($org, $actor, $entity, '2025-01-01', '0.0001');
        $report = app(ManagementBalanceSheet::class)->forEntity($org->id, $entity, '2025-01-01');

        $this->assertSame(['current' => '1234567890123456.1235', 'prior' => '1234567890123456.1234', 'variance' => '0.0001'], $report['totals']['assets']);
        $this->assertSame($report['totals']['assets'], $report['totals']['totalEquity']);
    }

    public function test_json_csv_and_finance_entry_use_scoped_positions_and_keep_failed_dates_out_of_downloads(): void
    {
        [$org, $actor, $entity] = $this->fixture('position-routes');
        [$otherOrg, , $otherEntity] = $this->fixture('position-private-other');
        $reader = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $reader, $reader->name, 'member', $actor);
        LedgerAccount::query()->ofEntity($org->id, $entity->id)->where('code', '521')->update(['display_name' => ' =1+1']);
        DB::table('legal_entities')->where('organization_id', $org->id)->where('id', $entity->id)->update(['name' => '+Synthetic, "label"']);
        $this->recordContribution($org, $actor, $entity, '2024-01-01', '1.1250');
        $this->recordContribution($org, $actor, $entity, '2025-01-01', '0.0001');
        $later = $this->recordContribution($org, $actor, $entity, '2025-01-02', '9.0000');
        $base = "/work/{$org->slug}/finance";
        $params = ['entity' => $entity->id, 'as_at' => '2025-01-01'];
        $json = $base.'/reports/balance-sheet';
        $csv = $base.'/export/balance-sheet';
        $xlsx = $base.'/export/balance-sheet.xlsx';
        $link = '?'.http_build_query($params);

        $this->getJson($json.$link)->assertUnauthorized();
        $this->actingAs($reader)->getJson("/work/{$otherOrg->slug}/finance/reports/balance-sheet")->assertNotFound();
        $this->getJson($json.$link)->assertForbidden();
        $this->get($xlsx.$link)->assertForbidden()->assertHeaderMissing('Content-Disposition');
        $this->actingAs(User::query()->findOrFail($actor->user_id));
        $this->getJson($json.'?'.http_build_query(['entity' => $otherEntity->id]))->assertNotFound();
        $this->getJson($csv.'?'.http_build_query(['entity' => $otherEntity->id]))->assertNotFound()->assertHeaderMissing('Content-Disposition');
        $this->get($xlsx.'?'.http_build_query(['entity' => $otherEntity->id]))->assertNotFound()->assertHeaderMissing('Content-Disposition');
        $this->get($base.'?'.http_build_query(['section' => 'reports', 'view' => 'balance', 'entity' => $entity->id]))->assertInertia(
            fn (AssertableInertia $page) => $page->where('section', 'reports')->where('entity.id', $entity->id),
        );
        $ok = $this->getJson($json.$link)->assertOk()
            ->assertJsonPath('entity.currency', 'XOF')->assertJsonPath('entity.name', '+Synthetic, "label"')
            ->assertJsonPath('asAt', '2025-01-01')->assertJsonPath('priorAsAt', '2024-01-01')
            ->assertJsonPath('totals.assets', ['current' => '1.1251', 'prior' => '1.1250', 'variance' => '0.0001'])
            ->assertJsonPath('groups.assets.0.name', ' =1+1')->assertJsonPath('balanced.current', true);
        $this->assertStringContainsString('no-store', (string) $ok->headers->get('Cache-Control'));
        $this->getJson($json.'?entity='.$entity->id)->assertOk()->assertJsonPath('asAt', '2026-06-10');

        $download = $this->get($csv.$link)->assertOk()
            ->assertDownload('management-balance-sheet-entity-'.$entity->id.'-2025-01-01.csv');
        $this->assertStringContainsString('no-store', (string) $download->headers->get('Cache-Control'));
        $stream = fopen('php://temp', 'r+');
        $this->assertIsResource($stream);
        fwrite($stream, $download->streamedContent());
        rewind($stream);
        $columns = fgetcsv($stream, escape: '');
        $this->assertSame(['Line', 'Group', 'Account', 'Name', 'Account ID', 'Entity ID', 'Entity name', 'Currency', 'As at', 'Prior as at', 'Current', 'Prior', 'Variance'], $columns);
        $found = null;
        while (($line = fgetcsv($stream, escape: '')) !== false) {
            if (($line[0] ?? null) === 'account' && ($line[1] ?? null) === 'assets') {
                $found = $line;
                break;
            }
        }
        fclose($stream);
        $this->assertSame([
            'account', 'assets', '521', "' =1+1", (string) $this->account($org, $entity, '521'), (string) $entity->id,
            "'+Synthetic, \"label\"", 'XOF', '2025-01-01', '2024-01-01', '1.1251', '1.1250', '0.0001',
        ], $found);

        if (ManagementWorkbook::available()) {
            $book = $this->get($xlsx.$link)->assertOk()->assertDownload('management-balance-sheet-entity-'.$entity->id.'-2025-01-01.xlsx');
            $this->assertStringContainsString('no-store', (string) $book->headers->get('Cache-Control'));
            $this->assertStringContainsString('private', (string) $book->headers->get('Cache-Control'));
            $this->assertStringNotContainsString('public', (string) $book->headers->get('Cache-Control'));
            $this->assertInstanceOf(BinaryFileResponse::class, $book->baseResponse);
            $path = $book->baseResponse->getFile()->getPathname();
            try {
                $zip = new ZipArchive;
                $this->assertTrue($zip->open($path));
                $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
                $this->assertIsString($xml);
                $this->assertStringContainsString(' =1+1', $xml);
                $this->assertStringContainsString('1.1251', $xml);
                $this->assertStringNotContainsString('<f>', $xml);
                $zip->close();
            } finally {
                unlink($path);
            }
        } else {
            $this->get($xlsx.$link)->assertStatus(503)->assertHeaderMissing('Content-Disposition');
        }

        DB::table('journal_entries')->where('id', $later->id)->update(['currency' => 'XAF']);
        // An older explicit report date remains independent of later anomalous records.
        $this->getJson($json.$link)->assertOk()->assertJsonPath('totals.assets.current', '1.1251');
        $blocked = '?'.http_build_query(['entity' => $entity->id, 'as_at' => '2025-01-02']);
        $this->getJson($json.$blocked)->assertConflict()->assertJsonPath('reportIssue.through', '2025-01-02')
            ->assertJsonPath('reportIssue.currencies.0', 'XAF')->assertJsonMissingPath('totals');
        $this->get($csv.$blocked)->assertConflict()->assertHeaderMissing('Content-Disposition');
        $this->get($xlsx.$blocked)->assertConflict()->assertHeaderMissing('Content-Disposition');
        foreach (['2026-06-11', '2025-02-29', ['2025-01-01']] as $invalid) {
            $bad = '?'.http_build_query(['entity' => $entity->id, 'as_at' => $invalid]);
            $this->getJson($json.$bad)->assertUnprocessable()->assertJsonValidationErrors('as_at');
            $this->get($csv.$bad)->assertUnprocessable()->assertHeaderMissing('Content-Disposition');
            $this->get($xlsx.$bad)->assertUnprocessable()->assertHeaderMissing('Content-Disposition');
        }
    }

    /** @return array{Organization, Membership, LegalEntitySummary} */
    private function fixture(string $slug): array
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic books', $slug);
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $entity = app(LegalEntities::class)->primary($org->id);
        $this->assertInstanceOf(LegalEntitySummary::class, $entity);
        app(ApplyChartOfAccounts::class)->handle($org, $entity->id);

        return [$org, $actor, $entity];
    }

    private function summary(Organization $org, int $id): LegalEntitySummary
    {
        $entity = app(LegalEntities::class)->find($org->id, $id);
        $this->assertInstanceOf(LegalEntitySummary::class, $entity);

        return $entity;
    }

    private function account(Organization $org, LegalEntitySummary $entity, string $code, ?int $class = null, ?string $category = null): int
    {
        if ($category !== null) {
            return LedgerAccount::query()->create([
                'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'code' => $code, 'name' => 'Synthetic account '.$code,
                'class' => $class, 'category' => $category, 'normal_side' => $category === 'income' ? 'credit' : 'debit', 'postable' => true, 'active' => true,
            ])->id;
        }

        return LedgerAccount::query()->ofEntity($org->id, $entity->id)->where('code', $code)->firstOrFail()->id;
    }

    private function recordContribution(Organization $org, Membership $actor, LegalEntitySummary $entity, string $date, string $amount): JournalEntry
    {
        return $this->record($org, $actor, $entity, $date, [
            [$this->account($org, $entity, '521'), $amount, '0'], [$this->account($org, $entity, '101'), '0', $amount],
        ]);
    }

    /** @param list<array{int, string, string}> $lines */
    private function record(Organization $org, Membership $actor, LegalEntitySummary $entity, string $date, array $lines, string $status = 'posted'): JournalEntry
    {
        return app(PostJournalEntry::class)->handle($org, $actor, [
            'legal_entity_id' => $entity->id, 'transaction_date' => $date, 'journal' => 'OD', 'description' => 'Synthetic report event',
            'currency' => $entity->currency, 'status' => $status,
            'lines' => array_map(static fn (array $line): array => ['ledger_account_id' => $line[0], 'debit' => $line[1], 'credit' => $line[2]], $lines),
        ]);
    }
}
