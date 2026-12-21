<?php

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Actions\PostTypedJournalEntry;
use Modules\Finance\Actions\ReverseJournalEntry;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\LedgerChart;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use PHPUnit\Framework\Assert;
use Tests\TestCase;

use function Pest\Laravel\seed;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    seed(JurisdictionPackSeeder::class);
});

/** @return array{0: Organization, 1: Membership, 2: int, 3: array<int, int>} org, actor, entity id, account ids by code */
function postingBooks(string $slug = 'posting'): array
{
    $founder = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'Posting '.$slug, $slug, 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $founder->id)->firstOrFail();
    $entityId = (int) DB::table('legal_entities')->where('organization_id', $org->id)->where('is_primary', true)->value('id');
    app(ApplyChartOfAccounts::class)->handle($org, $entityId);
    $ids = LedgerAccount::query()->where('legal_entity_id', $entityId)->pluck('id', 'code')->all();

    return [$org, $actor, $entityId, $ids];
}

/** @param array<int, int> $ids */
function postAccount(array $ids, string $code): int
{
    return $ids[(int) $code] ?? throw new RuntimeException('No account '.$code);
}

/**
 * @param  array<int, int>  $ids
 * @param  array{transaction_date?: string, currency?: string, journal?: string, status?: string, period_id?: int, credit_account?: int, credit?: string, lines?: list<array{ledger_account_id: int, debit: string|int, credit: string|int, memo?: string|null, project_id?: int|null}>}  $over
 * @return array{transaction_date: string, description: string, currency: string, journal: string, lines: list<array{ledger_account_id: int, debit: string|int, credit: string|int, memo?: string|null, project_id?: int|null}>, status?: string, period_id?: int}
 */
function postingData(array $ids, array $over = []): array
{
    $data = [
        'transaction_date' => $over['transaction_date'] ?? '2026-03-10', 'description' => 'Client payment', 'currency' => $over['currency'] ?? 'XOF', 'journal' => $over['journal'] ?? 'BQ',
        'lines' => $over['lines'] ?? [
            ['ledger_account_id' => postAccount($ids, '521'), 'debit' => '150000', 'credit' => 0],
            ['ledger_account_id' => $over['credit_account'] ?? postAccount($ids, '411'), 'debit' => 0, 'credit' => $over['credit'] ?? '150000'],
        ],
    ];
    if (isset($over['status'])) {
        $data['status'] = $over['status'];
    }
    if (isset($over['period_id'])) {
        $data['period_id'] = $over['period_id'];
    }

    return $data;
}

it('refuses a heading account and names a detailed account to use instead', function () {
    [$org, $actor, , $ids] = postingBooks();
    $data = postingData($ids, ['credit_account' => postAccount($ids, '41')]);

    try {
        app(PostJournalEntry::class)->handle($org, $actor, $data);
        Assert::fail('A heading must be refused.');
    } catch (ValidationException $e) {
        expect($e->errors()['lines'][0])->toBe('Choose a detailed account. 41 · Clients et comptes rattachés is a heading; post to 411 or one of its sub-accounts.');
    }
    expect(JournalEntry::query()->count())->toBe(0);
});

it('refuses an account of another entity of the same organisation', function () {
    [$org, $actor, $entityId, $ids] = postingBooks();
    $second = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Posting Benin', 'legal_form' => 'SARL', 'country' => 'BJ']);
    app(ApplyChartOfAccounts::class)->handle($org, $second->id);
    $foreign = LedgerAccount::query()->where('legal_entity_id', $second->id)->where('code', '411')->value('id');
    $data = postingData($ids, ['credit_account' => (int) $foreign]);

    expect(fn () => app(PostJournalEntry::class)->handle($org, $actor, $data))->toThrow(ValidationException::class, 'same legal entity');
    expect(JournalEntry::query()->count())->toBe(0);
});

it('refuses an unbalanced entry and gives the difference in the message', function () {
    [$org, $actor, , $ids] = postingBooks();
    $data = postingData($ids, ['credit' => '145000']);

    try {
        app(PostJournalEntry::class)->handle($org, $actor, $data);
        Assert::fail('An unbalanced entry must be refused.');
    } catch (ValidationException $e) {
        expect($e->errors()['lines'][0])->toBe('Debits and credits must be equal. The difference is 5 000 F CFA.');
    }
});

it('compares amounts as exact decimals, not floats', function () {
    [$org, $actor, , $ids] = postingBooks();
    $data = postingData($ids, ['lines' => [
        ['ledger_account_id' => postAccount($ids, '521'), 'debit' => '0.1000', 'credit' => 0],
        ['ledger_account_id' => postAccount($ids, '521'), 'debit' => '0.2000', 'credit' => 0],
        ['ledger_account_id' => postAccount($ids, '411'), 'debit' => 0, 'credit' => '0.3000'],
    ]]);

    $entry = app(PostJournalEntry::class)->handle($org, $actor, $data);

    expect($entry->status)->toBe('posted')
        ->and((float) DB::table('journal_lines')->where('entry_id', $entry->id)->sum('debit'))->toEqualWithDelta(0.3, 0.00001);
    $off = postingData($ids, ['lines' => [
        ['ledger_account_id' => postAccount($ids, '521'), 'debit' => '0.1000', 'credit' => 0],
        ['ledger_account_id' => postAccount($ids, '521'), 'debit' => '0.2000', 'credit' => 0],
        ['ledger_account_id' => postAccount($ids, '411'), 'debit' => 0, 'credit' => '0.3001'],
    ]]);
    expect(fn () => app(PostJournalEntry::class)->handle($org, $actor, $off))->toThrow(ValidationException::class);
});

it('refuses posting in a closed period', function () {
    [$org, $actor, $entityId, $ids] = postingBooks();
    $period = FiscalPeriod::create(['organization_id' => $org->id, 'legal_entity_id' => $entityId, 'starts' => '2025-01-01', 'ends' => '2025-01-31', 'status' => 'closed', 'closed_by' => $actor->id]);

    expect(fn () => app(PostJournalEntry::class)->handle($org, $actor, postingData($ids, ['transaction_date' => '2025-01-15'])))
        ->toThrow(ValidationException::class, 'closed fiscal period');
    expect(fn () => app(PostJournalEntry::class)->handle($org, $actor, postingData($ids, ['transaction_date' => '2025-01-15', 'period_id' => $period->id])))
        ->toThrow(ValidationException::class, 'closed fiscal period');
});

it('refuses an entry in a currency other than the entity currency', function () {
    [$org, $actor, , $ids] = postingBooks();

    expect(fn () => app(PostJournalEntry::class)->handle($org, $actor, postingData($ids, ['currency' => 'EUR'])))
        ->toThrow(ValidationException::class, 'keeps its books in XOF');
});

it('numbers an entry with the same journal code that is stored on it', function () {
    [$org, $actor, , $ids] = postingBooks();

    foreach (['VT', 'AC', 'BQ', 'CA', 'OD'] as $code) {
        $entry = app(PostJournalEntry::class)->handle($org, $actor, postingData($ids, ['journal' => $code]));
        expect($entry->journal_code)->toBe($code)
            ->and($entry->reference)->toStartWith($code.'-2026-');
    }
    expect(fn () => app(PostJournalEntry::class)->handle($org, $actor, postingData($ids, ['journal' => 'XX'])))->toThrow(ValidationException::class);
});

it('saves a draft without a number, and gives it one when it is posted', function () {
    [$org, $actor, , $ids] = postingBooks();
    $data = postingData($ids, ['status' => 'draft', 'credit' => '100']);

    $draft = app(PostJournalEntry::class)->handle($org, $actor, $data);

    expect($draft->status)->toBe('draft')->and($draft->reference)->toStartWith('DRAFT-')->and($draft->posted_at)->toBeNull();
    $fixed = postingData($ids, ['status' => 'posted']);
    $posted = app(PostJournalEntry::class)->handle($org, $actor, $fixed, $draft);
    expect($posted->id)->toBe($draft->id)->and($posted->status)->toBe('posted')->and($posted->reference)->toBe('BQ-2026-00001')
        ->and(DB::table('journal_lines')->where('entry_id', $draft->id)->count())->toBe(2);
});

it('reverses an entry once, in the same journal, and leaves the original alone', function () {
    [$org, $actor, , $ids] = postingBooks();
    $entry = app(PostJournalEntry::class)->handle($org, $actor, postingData($ids));

    $reversal = app(ReverseJournalEntry::class)->handle($org, $actor, $entry, null, '2026-03-12');

    expect($reversal->reversal_of_id)->toBe($entry->id)->and($reversal->journal_code)->toBe('BQ')->and($reversal->reference)->toBe('BQ-2026-00002')
        ->and($entry->refresh()->status)->toBe('posted')
        ->and(DB::table('journal_lines')->where('entry_id', $reversal->id)->where('ledger_account_id', postAccount($ids, '521'))->value('credit'))->toEqual(150000);
    expect(fn () => app(ReverseJournalEntry::class)->handle($org, $actor, $entry, null, '2026-03-13'))->toThrow(ValidationException::class);
    expect(fn () => app(ReverseJournalEntry::class)->handle($org, $actor, $reversal, null, '2026-03-13'))->toThrow(ValidationException::class);
});

it('posts typed entries through the roles of the entity chart', function () {
    [$org, $actor, , $ids] = postingBooks();

    $entry = app(PostTypedJournalEntry::class)->handle($org, $actor, ['kind' => 'Operating expense', 'date' => '2026-03-05', 'amount' => '25000', 'memo' => 'Office rent']);

    $lines = DB::table('journal_lines')->where('entry_id', $entry->id)->pluck('ledger_account_id')->all();
    expect($lines)->toContain(postAccount($ids, '638'))->toContain(postAccount($ids, '521'))->and($entry->journal_code)->toBe('BQ');
    expect(LedgerChart::account($org->id, 'overhead')->code)->toBe('638');
});
