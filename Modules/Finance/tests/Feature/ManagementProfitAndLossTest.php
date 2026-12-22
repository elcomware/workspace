<?php

namespace Modules\Finance\Tests\Feature;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Access\Actions\UpdateLegalEntity;
use Modules\Access\Models\LegalEntity;
use Modules\Finance\Actions\AddSubAccount;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\DiscardDraftEntry;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Actions\ReverseJournalEntry;
use Modules\Finance\Actions\SetAccountActive;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\Exports\ManagementWorkbook;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

final class ManagementProfitAndLossTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
    }

    public function test_reports_exact_posted_movements_comparisons_and_csv(): void
    {
        [$owner, $org, $actor, $entity, $ids] = $this->pnlBooks();
        $entityName = '=Synthetic, "entity" name';
        app(UpdateLegalEntity::class)->handle($org, $actor, LegalEntity::query()->whereKey($entity)->firstOrFail(), ['name' => $entityName]);
        $other = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Other entity', 'legal_form' => 'SARL', 'country' => 'BJ']);
        app(ApplyChartOfAccounts::class)->handle($org, $other->id);
        $otherIds = LedgerAccount::query()->ofEntity($org->id, $other->id)->pluck('id', 'code')->all();
        $this->pnlPost($org, $actor, $other->id, $otherIds['521'], $otherIds['706'], '2026-02-11', '7000');

        $make = app(AddSubAccount::class);
        $nonOrdinaryIncome = $make->handle($org, $actor, $entity, $ids['82'], '8212', '=Unsafe, "quoted" name');
        $nonOrdinaryExpense = $make->handle($org, $actor, $entity, $ids['83'], '8312', 'Exceptional expense');
        $unclassified = $make->handle($org, $actor, $entity, $ids['83'], '8313', 'Legacy inconsistent categorisation');
        $unclassified->forceFill(['category' => 'asset'])->save();

        $this->pnlPost($org, $actor, $entity, $ids['521'], $ids['706'], '2026-02-01', '150.1234');
        $this->pnlPost($org, $actor, $entity, $ids['706'], $ids['521'], '2026-02-10', '20');
        $this->pnlPost($org, $actor, $entity, $ids['521'], $nonOrdinaryIncome->id, '2026-02-28', '50.0010');
        $this->pnlPost($org, $actor, $entity, $ids['638'], $ids['521'], '2026-02-01', '25.0012');
        $this->pnlPost($org, $actor, $entity, $nonOrdinaryExpense->id, $ids['521'], '2026-02-28', '10');
        $reversed = $this->pnlPost($org, $actor, $entity, $ids['601'], $ids['521'], '2026-02-08', '15');
        app(ReverseJournalEntry::class)->handle($org, $actor, $reversed, null, '2026-02-09');
        $this->pnlPost($org, $actor, $entity, $unclassified->id, $ids['521'], '2026-02-12', '7');
        $this->pnlPost($org, $actor, $entity, $ids['521'], $ids['706'], '2025-02-01', '80');
        $this->pnlPost($org, $actor, $entity, $ids['638'], $ids['521'], '2025-02-28', '20.0001');
        $this->pnlPost($org, $actor, $entity, $nonOrdinaryExpense->id, $ids['521'], '2025-02-23', '2');
        app(SetAccountActive::class)->handle($org, $actor, $entity, $ids['601'], false);
        $this->pnlPost($org, $actor, $entity, $ids['521'], $ids['706'], '2026-01-31', '5000');
        $this->pnlPost($org, $actor, $entity, $ids['521'], $ids['706'], '2026-03-01', '6000');
        $this->pnlPost($org, $actor, $entity, $ids['521'], $ids['706'], '2026-02-11', '9000', 'draft');
        $discard = $this->pnlPost($org, $actor, $entity, $ids['521'], $ids['706'], '2026-02-11', '8000', 'draft');
        app(DiscardDraftEntry::class)->handle($org, $actor, $discard);

        $url = "/work/{$org->slug}/finance";
        $query = "?entity={$entity}&from=2026-02-01&to=2026-02-28";
        $report = $this->actingAs($owner)->getJson($url.'/reports/profit-and-loss'.$query)
            ->assertOk()->assertJsonPath('xlsxAvailable', ManagementWorkbook::available())->assertJsonPath('entity.currency', 'XOF')
            ->assertJsonPath('period', ['from' => '2026-02-01', 'to' => '2026-02-28'])
            ->assertJsonPath('prior', ['from' => '2025-02-01', 'to' => '2025-02-28'])
            ->assertJsonPath('totals.income', ['current' => '180.1244', 'prior' => '80.0000', 'variance' => '100.1244'])
            ->assertJsonPath('totals.expenses', ['current' => '35.0012', 'prior' => '22.0001', 'variance' => '13.0011'])
            ->assertJsonPath('totals.result', ['current' => '145.1232', 'prior' => '57.9999', 'variance' => '87.1233'])
            ->assertJsonPath('totals.unclassified.current', '-7.0000')
            ->assertJsonPath('warnings.0', ['key' => 'unclassified_accounts', 'count' => 1])
            ->assertJsonCount(2, 'groups.income')->assertJsonCount(3, 'groups.expenses')->assertJsonCount(1, 'groups.unclassified');
        $ledgerParams = [
            'section' => 'ledger', 'entity' => $entity, 'account' => $ids['601'], 'from' => '2026-02-01', 'to' => '2026-02-28',
        ];
        $report->assertJsonPath('groups.expenses.0.code', '601')
            ->assertJsonPath('groups.expenses.0.current', '0.0000')
            ->assertJsonPath('groups.expenses.0.ledger.current', $ledgerParams);
        $this->get($url.'?'.http_build_query($ledgerParams))->assertInertia(
            static fn (AssertableInertia $page) => $page->where('data.ledger.total', 2)->where('data.from', '2026-02-01')->where('data.to', '2026-02-28'),
        );

        $csv = $this->get($url.'/export/profit-and-loss'.$query)->assertOk()->assertDownload("management-profit-and-loss-entity-{$entity}-2026-02-01-to-2026-02-28.csv")->streamedContent();
        if (ManagementWorkbook::available()) {
            $book = $this->get($url.'/export/profit-and-loss.xlsx'.$query)->assertOk()->assertDownload("management-profit-and-loss-entity-{$entity}-2026-02-01-to-2026-02-28.xlsx");
            $book->assertHeader('Cache-Control', 'no-store, private');
            $this->assertInstanceOf(BinaryFileResponse::class, $book->baseResponse);
            $workbookPath = $book->baseResponse->getFile()->getPathname();
            try {
                $zip = new \ZipArchive;
                $this->assertTrue($zip->open($workbookPath));
                $workbookXml = $zip->getFromName('xl/workbook.xml');
                $worksheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
                $this->assertIsString($workbookXml);
                $this->assertIsString($worksheetXml);
                $this->assertStringContainsString('Income statement', $workbookXml);
                $this->assertStringContainsString('145.1232', $worksheetXml);
                $this->assertStringContainsString('=Unsafe, ', $worksheetXml);
                $this->assertStringNotContainsString('<f>', $worksheetXml);
                $zip->close();
            } finally {
                unlink($workbookPath);
            }
        } else {
            $this->get($url.'/export/profit-and-loss.xlsx'.$query)->assertStatus(503)->assertHeaderMissing('Content-Disposition');
        }
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            $this->fail('Could not open the in-memory CSV test stream.');
        }
        fwrite($stream, $csv);
        rewind($stream);
        $fields = ['Line', 'Group', 'Account', 'Name', 'Entity ID', 'Entity name', 'Currency', 'From', 'To', 'Prior from', 'Prior to', 'Current', 'Prior', 'Variance'];
        $this->assertSame($fields, fgetcsv($stream, escape: ''));
        $parsed = [];
        while (($record = fgetcsv($stream, escape: '')) !== false) {
            $parsed[] = array_combine($fields, $record);
        }
        fclose($stream);
        $csvResult = collect($parsed)->firstWhere('Line', 'result');
        $csvCustom = collect($parsed)->firstWhere('Account', '8212');
        $csvUnclassified = collect($parsed)->firstWhere('Account', '8313');
        expect($csvResult['Current'])->toBe('145.1232')->and($csvResult['Currency'])->toBe('XOF')
            ->and($csvResult['Entity ID'])->toBe((string) $entity)
            ->and($csvResult['Entity name'])->toBe("'".$entityName)
            ->and($csvResult['From'])->toBe('2026-02-01')
            ->and($csvResult['To'])->toBe('2026-02-28')
            ->and($csvResult['Prior from'])->toBe('2025-02-01')
            ->and($csvResult['Prior to'])->toBe('2025-02-28')
            ->and($csvUnclassified['Group'])->toBe('unclassified')
            ->and($csvUnclassified['Current'])->toBe('-7.0000')
            ->and($csvCustom['Name'])->toBe("'=Unsafe, \"quoted\" name")
            ->and($csvCustom['Variance'])->toBe('50.0010');
    }

    public function test_validates_dates_and_entity_scope_without_preparing_ledger(): void
    {
        [$owner, $org, $actor, $entity] = $this->pnlBooks();
        [$otherOwner, $other, , $otherEntity] = $this->pnlBooks('pnl-elsewhere');
        $base = "/work/{$org->slug}/finance";
        $this->actingAs($otherOwner)->getJson($base.'/reports/profit-and-loss')->assertNotFound();
        $this->getJson($base.'/export/profit-and-loss.xlsx')->assertNotFound()->assertHeaderMissing('Content-Disposition');
        $reader = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $reader, $reader->name, 'member', $actor);
        $this->actingAs($reader)->getJson($base.'/export/profit-and-loss.xlsx')->assertForbidden()->assertHeaderMissing('Content-Disposition');

        $this->actingAs($owner)->getJson($base.'/reports/profit-and-loss?entity='.$otherEntity)->assertNotFound();
        $this->getJson($base.'/export/profit-and-loss?entity='.$otherEntity)->assertNotFound();
        $this->getJson($base.'/export/profit-and-loss.xlsx?entity='.$otherEntity)->assertNotFound()->assertHeaderMissing('Content-Disposition');
        $this->get($base.'/export/profit-and-loss.xlsx?from=2026-02-30')->assertUnprocessable()->assertHeaderMissing('Content-Disposition')->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson($base.'/reports/profit-and-loss?entity=nope')->assertUnprocessable()->assertJsonValidationErrors('entity');
        $this->getJson($base.'/reports/profit-and-loss?from=2026-02-30')->assertUnprocessable()->assertJsonValidationErrors('from');
        $this->getJson($base.'/reports/profit-and-loss?from=2026-04-01&to=2026-03-01')->assertUnprocessable()->assertJsonValidationErrors('from');
        $this->getJson($base.'/reports/profit-and-loss?to=2026-02-01&as_at=2026-02-02')->assertUnprocessable()->assertJsonValidationErrors('as_at');
        $this->getJson($base.'/reports/profit-and-loss?to='.now()->addDay()->toDateString())->assertUnprocessable()->assertJsonValidationErrors('to');
        DB::table('legal_entities')->where('id', $entity)->update(['fiscal_year_start_month' => 7]);
        $periods = DB::table('fiscal_periods')->where('organization_id', $org->id)->count();
        $this->getJson($base.'/reports/profit-and-loss?entity='.$entity.'&as_at=2024-02-29')
            ->assertOk()->assertJsonPath('period.from', '2023-07-01')->assertJsonPath('period.to', '2024-02-29')->assertJsonPath('prior.to', '2023-02-28');
        expect(DB::table('fiscal_periods')->where('organization_id', $org->id)->count())->toBe($periods);
    }

    public function test_rejects_historical_amounts_in_another_currency(): void
    {
        [$owner, $org, $actor, $entity, $ids] = $this->pnlBooks();
        $this->pnlPost($org, $actor, $entity, $ids['521'], $ids['706'], '2025-02-01', '80');
        // Simulate a persisted pre-guard currency mismatch without using current settings.
        DB::table('legal_entities')->where('id', $entity)->update(['currency' => 'XAF']);

        $base = "/work/{$org->slug}/finance";
        $query = '?from=2026-02-01&to=2026-02-28';
        $this->actingAs($owner)->getJson($base.'/reports/profit-and-loss'.$query)->assertUnprocessable()->assertJsonValidationErrors('currency');
        $this->getJson($base.'/export/profit-and-loss'.$query)->assertUnprocessable()->assertJsonValidationErrors('currency');
        $this->get($base.'/export/profit-and-loss.xlsx'.$query)->assertUnprocessable()->assertJsonValidationErrors('currency')->assertHeaderMissing('Content-Disposition')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_full_postgres_numeric_precision(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL NUMERIC behavior is not implemented by SQLite.');
        }
        [$owner, $org, $actor, $entity, $ids] = $this->pnlBooks();
        $this->pnlPost($org, $actor, $entity, $ids['521'], $ids['706'], '2026-02-01', '1234567890123456.1234');
        $this->pnlPost($org, $actor, $entity, $ids['521'], $ids['706'], '2026-02-02', '0.0001');

        $this->actingAs($owner)->getJson("/work/{$org->slug}/finance/reports/profit-and-loss?from=2026-02-01&to=2026-02-28")
            ->assertOk()->assertJsonPath('totals.income.current', '1234567890123456.1235');
        if (ManagementWorkbook::available()) {
            foreach (['profit-and-loss', 'cash-movements'] as $report) {
                $book = $this->get("/work/{$org->slug}/finance/export/{$report}.xlsx?entity={$entity}&from=2026-02-01&to=2026-02-28")->assertOk();
                $this->assertInstanceOf(BinaryFileResponse::class, $book->baseResponse);
                $path = $book->baseResponse->getFile()->getPathname();
                try {
                    $zip = new \ZipArchive;
                    $this->assertTrue($zip->open($path));
                    $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
                    $this->assertIsString($xml);
                    $this->assertStringContainsString('1234567890123456.1235', $xml);
                    $this->assertStringNotContainsString('<f>', $xml);
                    $zip->close();
                } finally {
                    unlink($path);
                }
            }
        }
    }

    /** @return array{0: User, 1: Organization, 2: Membership, 3: int, 4: array<int|string, int>} */
    private function pnlBooks(string $slug = 'pnl-studio'): array
    {
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'P&L studio', $slug, 'XOF');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $entity = (int) DB::table('legal_entities')->where('organization_id', $org->id)->where('is_primary', true)->value('id');
        app(ApplyChartOfAccounts::class)->handle($org, $entity);

        return [$owner, $org, $actor, $entity, LedgerAccount::query()->ofEntity($org->id, $entity)->pluck('id', 'code')->map(static fn (mixed $id): int => (int) $id)->all()];
    }

    private function pnlPost(Organization $org, Membership $actor, int $entity, int $debit, int $credit, string $date, string $value, string $status = 'posted'): JournalEntry
    {
        return app(PostJournalEntry::class)->handle($org, $actor, [
            'legal_entity_id' => $entity, 'transaction_date' => $date, 'journal' => 'OD', 'description' => 'P&L synthetic test', 'currency' => 'XOF', 'status' => $status,
            'lines' => [['ledger_account_id' => $debit, 'debit' => $value, 'credit' => '0'], ['ledger_account_id' => $credit, 'debit' => '0', 'credit' => $value]],
        ]);
    }
}
