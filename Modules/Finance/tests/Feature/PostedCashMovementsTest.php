<?php

namespace Modules\Finance\Tests\Feature;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Actions\ReverseJournalEntry;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\Exports\ManagementWorkbook;
use Modules\Finance\Services\InvalidLedgerRange;
use Modules\Finance\Services\PostedCashMovements;
use Modules\Finance\Services\ReportCurrencyMismatch;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

final class PostedCashMovementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10));
    }

    public function test_exact_gross_and_net_with_internal_and_ambiguous_movements_kept_separate(): void
    {
        [$org, $actor, $entity] = $this->fixture();
        $cash = $this->account($org, $entity, '521');
        $petty = $this->account($org, $entity, '571');
        $transfer = $this->account($org, $entity, '585');
        $overdraft = $this->account($org, $entity, '561');
        $sales = $this->account($org, $entity, '701');
        $expense = $this->account($org, $entity, '601');
        $wallet = LedgerAccount::create([
            'organization_id' => $org->id, 'legal_entity_id' => $entity, 'code' => '551',
            'name' => 'Explicit synthetic wallet', 'category' => 'asset', 'normal_side' => 'debit',
            'class' => 5, 'postable' => true, 'active' => true,
        ])->id;
        $unmapped = LedgerAccount::create([
            'organization_id' => $org->id, 'legal_entity_id' => $entity, 'code' => '552',
            'name' => 'Unmapped synthetic wallet', 'category' => 'asset', 'normal_side' => 'debit',
            'class' => 5, 'postable' => true, 'active' => true, 'section' => 'BS_CASH_ASSET',
        ])->id;
        BankAccount::create([
            'organization_id' => $org->id, 'legal_entity_id' => $entity, 'ledger_account_id' => $wallet,
            'name' => 'Synthetic wallet', 'currency' => 'XOF', 'masked_number' => '••02',
        ]);
        // Even an erroneous explicit link must never count a clearing account or cash credit.
        foreach ([$transfer, $overdraft] as $index => $ledger) {
            BankAccount::create([
                'organization_id' => $org->id, 'legal_entity_id' => $entity, 'ledger_account_id' => $ledger,
                'name' => 'Ambiguous treasury link '.$index, 'currency' => 'XOF', 'masked_number' => '••99',
            ]);
        }
        $this->record($org, $actor, $entity, '2026-01-31', [[$cash, '700', '0'], [$sales, '0', '700']]);
        $this->record($org, $actor, $entity, '2026-02-01', [[$cash, '100.1234', '0'], [$sales, '0', '100.1234']]);
        $this->record($org, $actor, $entity, '2026-02-02', [[$expense, '20.0001', '0'], [$cash, '0', '20.0001']]);
        $this->record($org, $actor, $entity, '2026-02-03', [[$petty, '15.4444', '0'], [$cash, '0', '15.4444']]);
        $this->record($org, $actor, $entity, '2026-02-04', [[$transfer, '7', '0'], [$cash, '0', '7']]);
        $this->record($org, $actor, $entity, '2026-02-05', [[$cash, '8', '0'], [$overdraft, '0', '8']]);
        $this->record($org, $actor, $entity, '2026-02-06', [[$cash, '12', '0'], [$petty, '0', '10'], [$sales, '0', '2']]);
        $this->record($org, $actor, $entity, '2026-02-07', [[$wallet, '5', '0'], [$sales, '0', '5']]);
        $this->record($org, $actor, $entity, '2026-02-08', [[$unmapped, '45', '0'], [$sales, '0', '45']]);
        $this->record($org, $actor, $entity, '2026-02-09', [[$cash, '3', '0'], [$sales, '0', '3']], 'draft');
        $original = $this->record($org, $actor, $entity, '2026-02-10', [[$cash, '9', '0'], [$sales, '0', '9']]);
        app(ReverseJournalEntry::class)->handle($org, $actor, $original, null, '2026-02-11');
        LedgerAccount::query()->whereKey($petty)->update(['active' => false]);

        $service = app(PostedCashMovements::class);
        $report = $service->forEntity($org->id, $entity, '2026-02-01', '2026-02-10');
        $this->assertSame('XOF', $report['currency']);
        $this->assertSame('2026-02-01', $report['from']);
        $this->assertSame('2026-02-10', $report['through']);
        $this->assertSame(['inflow' => '149.5678', 'outflow' => '52.4445', 'net' => '97.1233', 'entries' => 8], $report['total']);
        $this->assertSame(['inflow' => '114.1234', 'outflow' => '20.0001', 'net' => '94.1233', 'entries' => 4], $report['breakdown']['simple']);
        $this->assertSame(['inflow' => '15.4444', 'outflow' => '15.4444', 'net' => '0.0000', 'entries' => 1], $report['breakdown']['internal']);
        $this->assertSame(['inflow' => '20.0000', 'outflow' => '17.0000', 'net' => '3.0000', 'entries' => 3], $report['breakdown']['unresolved']);
        $this->assertSame([$cash, $wallet, $petty], array_column($report['accounts'], 'id'));
        $this->assertFalse($report['accounts'][2]['active']);
        $this->assertSame('5.4444', $report['accounts'][2]['net']);
        $this->assertSame('88.1233', $service->forEntity($org->id, $entity, '2026-02-01', '2026-02-11')['total']['net']);
        $this->assertSame('0.0000', $service->forEntity($org->id, $entity, '2026-02-08', '2026-02-09')['total']['net']);
    }

    public function test_currency_guard_is_scoped_to_tracked_posted_movements_and_range_is_strict(): void
    {
        [$org, $actor, $entity] = $this->fixture();
        [$foreignOrg, $foreignActor, $foreignEntity] = $this->fixture('independent');
        $other = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Other entity', 'legal_form' => 'SARL', 'country' => 'BJ']);
        app(ApplyChartOfAccounts::class)->handle($org, $other->id);
        $sales = $this->account($org, $entity, '701');
        $cash = $this->account($org, $entity, '521');
        $receipt = $this->record($org, $actor, $entity, '2026-02-04', [[$cash, '14.0011', '0'], [$sales, '0', '14.0011']]);
        $correction = $this->record($org, $actor, $entity, '2026-02-04', [[$this->account($org, $entity, '411'), '80', '0'], [$sales, '0', '80']]);
        foreach ([[$org, $actor, $other->id], [$foreignOrg, $foreignActor, $foreignEntity]] as [$holding, $member, $scope]) {
            $offScope = $this->record($holding, $member, $scope, '2026-02-04', [
                [$this->account($holding, $scope, '521'), '90', '0'], [$this->account($holding, $scope, '701'), '0', '90'],
            ]);
            $offScope->update(['currency' => 'EUR']);
        }
        $correction->update(['currency' => 'USD']);
        $receipt->update(['currency' => 'EUR']);
        $service = app(PostedCashMovements::class);
        $this->assertSame('0.0000', $service->forEntity($org->id, $entity, '2026-02-01', '2026-02-03')['total']['net']);
        try {
            $service->forEntity($org->id, $entity, '2026-02-04', '2026-02-04');
            $this->fail('A tracked posting in another currency must prevent a report.');
        } catch (ReportCurrencyMismatch $issue) {
            $this->assertSame(['EUR'], $issue->currencies);
            $this->assertSame('XOF', $issue->expectedCurrency);
            $this->assertSame('2026-02-04', $issue->from);
            $this->assertSame('2026-02-04', $issue->through);
        }
        $this->expectException(InvalidLedgerRange::class);
        $service->forEntity($org->id, $entity, '2026-02-30', '2026-03-04');
    }

    public function test_the_maximum_iso_date_includes_ordinary_and_endpoint_postings(): void
    {
        [$org, $actor, $entity] = $this->fixture();
        $cash = $this->account($org, $entity, '521');
        $sales = $this->account($org, $entity, '701');
        $this->record($org, $actor, $entity, '2026-02-04', [[$cash, '10.1234', '0'], [$sales, '0', '10.1234']]);
        $edge = $this->record($org, $actor, $entity, '2026-02-05', [[$cash, '7.0001', '0'], [$sales, '0', '7.0001']]);
        // This synthetic storage fixture tests the report bound, not a permission to post far in the future.
        $edge->update(['transaction_date' => '9999-12-31']);

        $service = app(PostedCashMovements::class);
        $this->assertSame('17.1235', $service->forEntity($org->id, $entity, '2026-02-04', '9999-12-31')['total']['inflow']);
        $this->assertSame('10.1234', $service->forEntity($org->id, $entity, '2026-02-04', '2026-02-04')['total']['inflow']);
        $this->assertSame('7.0001', $service->forEntity($org->id, $entity, '9999-12-31', '9999-12-31')['total']['inflow']);
    }

    public function test_report_and_csv_have_the_same_authorized_exact_scope(): void
    {
        [$org, $actor, $entity] = $this->fixture();
        [, , $foreignEntity] = $this->fixture('foreign-http');
        $cash = $this->account($org, $entity, '521');
        $sales = $this->account($org, $entity, '701');
        LedgerAccount::query()->whereKey($cash)->update(['display_name' => '=Synthetic cash name']);
        $entry = $this->record($org, $actor, $entity, '2026-02-03', [[$cash, '81.4321', '0'], [$sales, '0', '81.4321']]);
        $this->record($org, $actor, $entity, '2026-02-04', [[$cash, '9', '0'], [$sales, '0', '9']]);
        $base = "/work/{$org->slug}/finance";
        $query = http_build_query(['entity' => $entity, 'from' => '2026-02-03', 'to' => '2026-02-03']);
        $path = '/cash-movements?';
        $this->actingAs(User::factory()->create())->getJson($base.'/reports'.$path.$query)->assertNotFound();
        $this->getJson($base.'/export/cash-movements.xlsx?'.$query)->assertNotFound()->assertHeaderMissing('Content-Disposition');
        $reader = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $reader, $reader->name, 'member', $actor);
        $this->actingAs($reader)->getJson($base.'/export/cash-movements.xlsx?'.$query)->assertForbidden()->assertHeaderMissing('Content-Disposition');
        $this->actingAs(User::query()->findOrFail($actor->user_id));
        $this->getJson($base.'/reports'.$path.$query)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('xlsxAvailable', ManagementWorkbook::available())->assertJsonPath('entityId', $entity)->assertJsonPath('currency', 'XOF')
            ->assertJsonPath('from', '2026-02-03')->assertJsonPath('through', '2026-02-03')
            ->assertJsonPath('total.inflow', '81.4321')->assertJsonPath('breakdown.simple.net', '81.4321');
        $download = $this->get($base.'/export'.$path.$query)->assertOk()
            ->assertDownload("posted-cash-movements-entity-{$entity}-2026-02-03-to-2026-02-03.csv")
            ->assertHeader('Cache-Control', 'no-store, private')->streamedContent();
        if (ManagementWorkbook::available()) {
            $book = $this->get($base.'/export/cash-movements.xlsx?'.$query)->assertOk()->assertDownload("posted-cash-movements-entity-{$entity}-2026-02-03-to-2026-02-03.xlsx");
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
                $this->assertStringContainsString('Posted cash movements', $workbookXml);
                $this->assertStringContainsString('81.4321', $worksheetXml);
                $this->assertStringContainsString('=Synthetic cash name', $worksheetXml);
                $this->assertStringNotContainsString('<f>', $worksheetXml);
                $zip->close();
            } finally {
                unlink($workbookPath);
            }
        } else {
            $this->get($base.'/export/cash-movements.xlsx?'.$query)->assertStatus(503)->assertHeaderMissing('Content-Disposition');
        }
        $this->assertStringContainsString("total,,,{$entity},XOF,2026-02-03,2026-02-03,81.4321,0.0000,81.4321,1", $download);
        $this->assertStringContainsString("'=Synthetic cash name", $download);
        $this->assertStringContainsString('non-statutory', $download);
        $this->getJson($base.'/reports'.$path.'entity='.$foreignEntity)->assertNotFound();
        $this->getJson($base.'/export'.$path.'entity='.$foreignEntity)->assertNotFound();
        $this->getJson($base.'/export/cash-movements.xlsx?entity='.$foreignEntity)->assertNotFound()->assertHeaderMissing('Content-Disposition');
        $this->get($base.'/export/cash-movements.xlsx?from=2026-02-04&to=2026-02-03')->assertUnprocessable()->assertHeaderMissing('Content-Disposition')->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson($base.'/reports'.$path.'from=2026-02-30&to=2026-03-02')->assertUnprocessable();
        $this->getJson($base.'/reports'.$path.'from=2026-02-04&to=2026-02-03')->assertUnprocessable();
        $this->getJson($base.'/reports'.$path.'to=9999-12-31')->assertUnprocessable();
        $entry->update(['currency' => 'EUR']);
        $this->getJson($base.'/reports'.$path.$query)->assertConflict()->assertJsonPath('reportIssue.currencies', ['EUR']);
        $this->get($base.'/export'.$path.$query)->assertConflict()->assertHeaderMissing('Content-Disposition');
        $this->get($base.'/export/cash-movements.xlsx?'.$query)->assertConflict()->assertHeaderMissing('Content-Disposition')->assertHeader('Cache-Control', 'no-store, private');
    }

    /** @return array{Organization, Membership, int} */
    private function fixture(string $suffix = 'movement'): array
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic movements', 'cash-'.$suffix);
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        $entity = app(LegalEntities::class)->primary($org->id);
        $this->assertNotNull($entity);
        app(ApplyChartOfAccounts::class)->handle($org, $entity->id);

        return [$org, $actor, $entity->id];
    }

    private function account(Organization $org, int $entity, string $code): int
    {
        return LedgerAccount::query()->ofEntity($org->id, $entity)->where('code', $code)->sole()->id;
    }

    /** @param list<array{int, string, string}> $lines */
    private function record(Organization $org, Membership $actor, int $entity, string $date, array $lines, string $status = 'posted'): JournalEntry
    {
        return app(PostJournalEntry::class)->handle($org, $actor, [
            'legal_entity_id' => $entity, 'transaction_date' => $date, 'journal' => 'BQ', 'description' => 'Synthetic cash movement',
            'currency' => 'XOF', 'status' => $status,
            'lines' => array_map(static fn (array $line): array => ['ledger_account_id' => $line[0], 'debit' => $line[1], 'credit' => $line[2]], $lines),
        ]);
    }
}
