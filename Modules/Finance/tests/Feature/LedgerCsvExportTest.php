<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Models\LedgerAccount;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

uses(TestCase::class, RefreshDatabase::class);

it('immediately exports all in-scope posted movements past 500 with ordered running balances', function () {
    seed(JurisdictionPackSeeder::class);
    $founder = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'CSV Studio', 'csv-studio', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $founder->id)->firstOrFail();
    $entity = (int) DB::table('legal_entities')->where('organization_id', $org->id)->where('is_primary', true)->value('id');
    app(ApplyChartOfAccounts::class)->handle($org, $entity);
    $ids = LedgerAccount::query()->where('legal_entity_id', $entity)->pluck('id', 'code')->all();
    $post = function (string $date, string $description, string $amount, ?string $memo = null, bool $cashCredit = false) use ($org, $actor, $entity, $ids): void {
        app(PostJournalEntry::class)->handle($org, $actor, [
            'legal_entity_id' => $entity, 'transaction_date' => $date, 'journal' => 'OD', 'description' => $description, 'currency' => 'XOF',
            'lines' => [
                ['ledger_account_id' => $ids['521'], 'debit' => $cashCredit ? 0 : $amount, 'credit' => $cashCredit ? $amount : 0, 'memo' => $memo],
                ['ledger_account_id' => $ids['101'], 'debit' => $cashCredit ? $amount : 0, 'credit' => $cashCredit ? 0 : $amount],
            ],
        ]);
    };
    $post('2025-12-31', 'Opening before the range', '100.2500');
    $post('2026-02-01', 'After the range', '999.0000');
    $post('2026-01-31', 'Inclusive end', '2.5000');

    for ($i = 1; $i <= 501; $i++) {
        $post('2026-01-01', 'Movement '.$i, '1.1250', $i === 501 ? 'Memo, selected over description' : null, cashCredit: $i === 501);
    }

    $otherEntity = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'CSV Benin', 'legal_form' => 'SARL', 'country' => 'BJ']);
    app(ApplyChartOfAccounts::class)->handle($org, $otherEntity->id);
    $otherCash = LedgerAccount::query()->where('legal_entity_id', $otherEntity->id)->where('code', '521')->firstOrFail();
    $url = "/work/{$org->slug}/finance/export/ledger?entity={$entity}&from=2026-01-01&to=2026-01-31&account=";
    actingAs($founder)->get($url.$otherCash->id)->assertNotFound();

    $outsider = User::factory()->create();
    actingAs($outsider)->get($url.$ids['521'])->assertNotFound();

    DB::enableQueryLog();
    DB::flushQueryLog();
    $response = actingAs($founder)->get($url.$ids['521'])->assertOk()->assertDownload('general-ledger-521.csv');
    $csv = $response->streamedContent();
    $windows = count(array_filter(DB::getQueryLog(), static fn (array $query): bool => str_contains($query['query'], 'as running')));
    DB::disableQueryLog();
    DB::flushQueryLog();

    $rows = array_map(static fn (string $row): array => str_getcsv($row, ',', '"', ''), explode("\n", rtrim($csv, "\r\n")));

    expect($rows)->toHaveCount(503)
        ->and($rows[0])->toBe(['Date', 'Journal', 'Reference', 'Description', 'Debit', 'Credit', 'Balance'])
        ->and($rows[1][3])->toBe('Movement 1')
        ->and(array_slice($rows[1], 4))->toBe(['1.1250', '0.0000', '101.3750'])
        ->and($rows[500][3])->toBe('Movement 500')
        ->and($rows[501][3])->toBe('Memo, selected over description')
        ->and(array_slice($rows[501], 4))->toBe(['0.0000', '1.1250', '661.6250'])
        ->and($rows[502][0])->toBe('2026-01-31')
        ->and($rows[502][3])->toBe('Inclusive end')
        ->and($rows[502][6])->toBe('664.1250')
        ->and($windows)->toBe(1);
});
