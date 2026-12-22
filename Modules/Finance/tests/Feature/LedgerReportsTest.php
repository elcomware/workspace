<?php

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Finance\Actions\AddSubAccount;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\ClosePeriod;
use Modules\Finance\Actions\CreateNextFiscalYear;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Actions\ReopenPeriod;
use Modules\Finance\Actions\SetAccountActive;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\BankingData;
use Modules\Finance\Services\LedgerReports;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

use function Pest\Laravel\seed;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    seed(JurisdictionPackSeeder::class);
});

/** @return array{0: Organization, 1: Membership, 2: int, 3: array<int, int>} */
function reportBooks(): array
{
    $founder = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'Report Studio', 'report-studio', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $founder->id)->firstOrFail();
    $entityId = (int) DB::table('legal_entities')->where('organization_id', $org->id)->where('is_primary', true)->value('id');
    app(ApplyChartOfAccounts::class)->handle($org, $entityId);
    $ids = LedgerAccount::query()->where('legal_entity_id', $entityId)->pluck('id', 'code')->all();

    return [$org, $actor, $entityId, $ids];
}

/** @param array<int, int> $ids */
function reportPost(Organization $org, Membership $actor, int $entityId, array $ids, string $date, string $debit, string $credit, string $amount, string $journal = 'OD'): void
{
    app(PostJournalEntry::class)->handle($org, $actor, [
        'legal_entity_id' => $entityId, 'transaction_date' => $date, 'journal' => $journal, 'description' => 'Test '.$date.' '.$amount, 'currency' => 'XOF',
        'lines' => [['ledger_account_id' => $ids[$debit] ?? 0, 'debit' => $amount, 'credit' => 0], ['ledger_account_id' => $ids[$credit] ?? 0, 'debit' => 0, 'credit' => $amount]],
    ]);
}

it('balances the trial balance and keeps opening plus movements equal to closing for every account', function () {
    [$org, $actor, $entityId, $ids] = reportBooks();
    reportPost($org, $actor, $entityId, $ids, '2025-12-20', '521', '101', '1000000');
    reportPost($org, $actor, $entityId, $ids, '2026-02-10', '411', '706', '300000');
    reportPost($org, $actor, $entityId, $ids, '2026-02-28', '521', '411', '120000', 'BQ');
    reportPost($org, $actor, $entityId, $ids, '2026-03-01', '638', '521', '45000');

    $trial = app(LedgerReports::class)->trialBalance($org->id, $entityId, '2026-02-28', '2026-01-01');

    expect($trial['balanced'])->toBeTrue()->and($trial['totals']['close_debit'])->toBe($trial['totals']['close_credit']);
    foreach ($trial['rows'] as $row) {
        $open = bcsub($row['open_debit'], $row['open_credit'], 4);
        $move = bcsub($row['move_debit'], $row['move_credit'], 4);
        $close = bcsub($row['close_debit'], $row['close_credit'], 4);
        expect(bcadd($open, $move, 4))->toBe($close);
    }
    $cash = collect($trial['rows'])->firstWhere('code', '521');
    expect($cash['open_debit'])->toBe('1000000.0000')->and($cash['move_debit'])->toBe('120000.0000')->and($cash['close_debit'])->toBe('1120000.0000');
    // The entry of 1 March is after the "as at" date.
    expect(collect($trial['rows'])->firstWhere('code', '638'))->toBeNull();
});

it('shows a running balance in the general ledger', function () {
    [$org, $actor, $entityId, $ids] = reportBooks();
    reportPost($org, $actor, $entityId, $ids, '2025-12-20', '521', '101', '1000');
    reportPost($org, $actor, $entityId, $ids, '2026-01-05', '521', '706', '500');
    reportPost($org, $actor, $entityId, $ids, '2026-01-09', '638', '521', '200');

    $ledger = app(LedgerReports::class)->ledger($org->id, $entityId, ($ids['521'] ?? 0), '2026-01-01', '2026-01-31');

    expect($ledger['opening'])->toBe('1000.0000')->and($ledger['closing'])->toBe('1300.0000')->and($ledger['total'])->toBe(2)
        ->and(array_column($ledger['rows'], 'balance'))->toBe(['1500.0000', '1300.0000']);
});

it('never shows an entry of one entity in the books of another', function () {
    [$org, $actor, $entityA, $idsA] = reportBooks();
    $second = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Report Benin', 'legal_form' => 'SARL', 'country' => 'BJ']);
    app(ApplyChartOfAccounts::class)->handle($org, $second->id);
    $idsB = LedgerAccount::query()->where('legal_entity_id', $second->id)->pluck('id', 'code')->all();
    reportPost($org, $actor, $entityA, $idsA, '2026-02-10', '411', '706', '777000');

    $other = app(LedgerReports::class)->trialBalance($org->id, $second->id, '2026-12-31', '2026-01-01');
    $ledger = app(LedgerReports::class)->ledger($org->id, $second->id, $idsB['411'], '2026-01-01', '2026-12-31');

    expect($other['rows'])->toBe([])->and($ledger['total'])->toBe(0)->and($ledger['closing'])->toBe('0.0000');
});

it('closes a period only when it is clean, and reopens it with a reason that stays in the history', function () {
    [$org, $actor, $entityId, $ids] = reportBooks();
    reportPost($org, $actor, $entityId, $ids, '2026-01-10', '521', '101', '1000');
    app(PostJournalEntry::class)->handle($org, $actor, [
        'legal_entity_id' => $entityId, 'transaction_date' => '2026-01-12', 'journal' => 'OD', 'description' => 'Waiting', 'currency' => 'XOF', 'status' => 'draft',
        'lines' => [['ledger_account_id' => ($ids['521'] ?? 0), 'debit' => 5, 'credit' => 0]],
    ]);
    $period = FiscalPeriod::query()->where('legal_entity_id', $entityId)->whereDate('starts', '2026-01-01')->firstOrFail();

    expect(fn () => app(ClosePeriod::class)->handle($org, $actor, $period))->toThrow(ValidationException::class, 'draft entry');
    DB::table('journal_entries')->where('description', 'Waiting')->update(['status' => 'void']);
    app(ClosePeriod::class)->handle($org, $actor, $period);
    expect($period->refresh()->status)->toBe('closed');
    expect(fn () => reportPost($org, $actor, $entityId, $ids, '2026-01-20', '521', '101', '10'))->toThrow(ValidationException::class, 'closed fiscal period');

    expect(fn () => app(ReopenPeriod::class)->handle($org, $actor, $period, ' '))->toThrow(ValidationException::class);
    app(ReopenPeriod::class)->handle($org, $actor, $period, 'A supplier bill was missing');
    expect($period->refresh()->status)->toBe('open')
        ->and(DB::table('fiscal_period_events')->where('period_id', $period->id)->orderBy('id')->pluck('action')->all())->toBe(['closed', 'reopened']);
});

it('creates the next fiscal year of twelve months once', function () {
    [$org, $actor, $entityId] = reportBooks();
    $before = FiscalPeriod::query()->where('legal_entity_id', $entityId)->count();

    app(CreateNextFiscalYear::class)->handle($org, $actor, $entityId);

    expect(FiscalPeriod::query()->where('legal_entity_id', $entityId)->count())->toBe($before + 12);
});

it('adds a sub-account with the code of its parent and refuses to deactivate an account with a balance', function () {
    [$org, $actor, $entityId, $ids] = reportBooks();
    expect(fn () => app(AddSubAccount::class)->handle($org, $actor, $entityId, ($ids['521'] ?? 0), '5', 'Wrong'))->toThrow(ValidationException::class, 'must start with 521');
    $sub = app(AddSubAccount::class)->handle($org, $actor, $entityId, ($ids['521'] ?? 0), '5211', 'Ecobank');
    expect($sub->category)->toBe('asset')->and($sub->class)->toBe(5)->and($sub->normal_side)->toBe('debit');
    reportPost($org, $actor, $entityId, [5211 => $sub->id, 101 => ($ids['101'] ?? 0)], '2026-02-01', '5211', '101', '900');

    expect(fn () => app(SetAccountActive::class)->handle($org, $actor, $entityId, $sub->id, false))->toThrow(ValidationException::class, 'balance is not zero');
    expect(fn () => app(SetAccountActive::class)->handle($org, $actor, $entityId, ($ids['521'] ?? 0), false))->toThrow(ValidationException::class);
    $unused = app(AddSubAccount::class)->handle($org, $actor, $entityId, ($ids['521'] ?? 0), '5212', 'Unused');
    expect(app(SetAccountActive::class)->handle($org, $actor, $entityId, $unused->id, false)->active)->toBeFalse();
});

it('excludes later same-month cash postings and bank transactions from the selected as-at date', function () {
    [$org, $actor, $entity, $ids] = reportBooks();
    reportPost($org, $actor, $entity, $ids, '2026-01-31', '521', '101', '1000');
    reportPost($org, $actor, $entity, $ids, '2026-02-12', '521', '706', '250');
    reportPost($org, $actor, $entity, $ids, '2026-02-15', '638', '521', '50');
    reportPost($org, $actor, $entity, $ids, '2026-02-16', '521', '706', '900');
    reportPost($org, $actor, $entity, $ids, '2026-02-28', '638', '521', '700');
    $bank = DB::table('bank_accounts')->insertGetId([
        'organization_id' => $org->id, 'legal_entity_id' => $entity, 'ledger_account_id' => $ids['521'],
        'name' => 'Synthetic statement account', 'currency' => 'XOF', 'masked_number' => '0001',
    ]);
    foreach ([['2026-02-12', 'ASAT-IN', '250'], ['2026-02-15', 'ASAT-OUT', '-50'], ['2026-02-16', 'FUTURE-IN', '900'], ['2026-02-28', 'FUTURE-OUT', '-700']] as [$date, $reference, $amount]) {
        DB::table('bank_transactions')->insert([
            'organization_id' => $org->id, 'bank_id' => $bank, 'booked_on' => $date, 'reference' => $reference, 'amount' => $amount,
        ]);
    }
    $reports = app(LedgerReports::class);
    expect($reports->cashByMonth($org->id, $entity, '2026-02-15', 2))->toBe([
        ['month' => '2026-01', 'in' => '1000.0000', 'out' => '0.0000'],
        ['month' => '2026-02', 'in' => '250.0000', 'out' => '50.0000'],
    ]);
    $banking = app(BankingData::class)->forEntity($org->id, $entity, '2026-02-15');
    expect($banking['total'])->toBe('1200.0000')
        ->and(array_column($banking['transactions'], 'reference'))->toBe(['ASAT-OUT', 'ASAT-IN'])
        ->and(array_column($banking['transactions'], 'amount'))->toBe(['-50.0000', '250.0000']);
    expect($reports->cashByMonth($org->id, $entity, '2026-02-28', 2)[1])->toBe(['month' => '2026-02', 'in' => '1150.0000', 'out' => '750.0000']);
    expect(app(BankingData::class)->forEntity($org->id, $entity, '2026-02-28')['total'])->toBe('1400.0000');
});
